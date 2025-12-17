# Paysera Service Architecture (Funds Transfer API)

This document describes the architecture and design decisions for the funds transfer API built with **Symfony 8**, **PHP 8.4**, **MySQL 8**, and **Redis**.

---

## 1. High-Level Overview

- **Domain**: money transfers between accounts.
- **Transport**: JSON-over-HTTP REST API.
- **Persistence**: MySQL 8 (Doctrine ORM).
- **Caching / Coordination**: Redis (PHP `ext-redis`).
- **Style**: Clean, service-oriented application layer with DTOs, repositories, and controllers as thin HTTP adapters.

Primary responsibilities:
- Guarantee **atomic, consistent transfers** between two accounts.
- Be **safe under concurrency** (no double-spends).
- Be **testable** (unit + integration).
- Be ready for **horizontal scaling** (multiple PHP instances).

---

## 2. Data Model & Database Layout

### 2.1 `Account` Entity

File: `src/Entity/Account.php`  
Table: `accounts`

Key fields:
- `id` (int, PK, auto-increment)
- `accountNumber` (string, unique) – external identifier, e.g. `ACC-001`.
- `balance` (int) – stored in **cents** to avoid floating-point issues.
- `version` (int, `#[ORM\Version]`) – used by Doctrine for optimistic locking.
- `createdAt`, `updatedAt` (datetime_immutable)

Important decisions:
- **Integer balances**: all amounts are stored as integer cents to avoid rounding issues.
- **Version field**: supports optimistic locking and future advanced concurrency scenarios.

Schema is created via Doctrine migrations:
- `migrations/Version20251216000100.php` – creates `accounts` and `transfers`.
- `migrations/Version20251216000200.php` – adjusts default for `accounts.version`.

### 2.2 `Transfer` Entity

File: `src/Entity/Transfer.php`  
Table: `transfers`

Key fields:
- `id` (int, PK)
- `reference` (string, unique) – opaque transfer reference (e.g., `tr_abcdef1234`).
- `fromAccount` (FK to `accounts.id`)
- `toAccount` (FK to `accounts.id`)
- `amount` (int, cents)
- `status` (string, e.g. `completed`)
- `createdAt` (datetime_immutable)

Purpose:
- Immutable audit log of each successful transfer.
- Designed for easy extension (e.g., `pending`, `failed`, reason codes).

---

## 3. Application Layer & Business Logic

### 3.1 DTOs

Directory: `src/Dto/`

- `TransferRequest`
  - Public properties: `fromAccount`, `toAccount`, `amount` (string).
  - Uses Symfony Validator constraints to ensure:
    - Non-empty accounts.
    - `amount` matches `^\d+(\.\d{1,2})?$` (positive, up to 2 decimals).

- `TransferResponse`
  - Immutable response DTO: `reference`, `fromAccount`, `toAccount`, `amountCents`, `status`.

DTOs decouple the HTTP payload from internal entities and enforce validation at the boundary.

### 3.2 Repositories

Directory: `src/Repository/`

- `AccountRepository`
  - Extends `ServiceEntityRepository<Account>`.
  - Adds `findOneByAccountNumberForUpdate(string $accountNumber)`:
    - Uses Doctrine **pessimistic write lock** (`LockMode::PESSIMISTIC_WRITE`) so two transfers can’t modify the same account row simultaneously within the same DB.
  - `save(Account $account)` helper.

- `TransferRepository`
  - Standard repository for transfers (currently used implicitly by `EntityManager`).

Repositories provide a narrow persistence API to the rest of the application.

### 3.3 Transfer Service

File: `src/Service/TransferService.php`

Dependencies (via autowiring / constructor injection):
- `EntityManagerInterface`
- `AccountRepository`
- `TransferRepository`
- `RedisLockManager`
- `LoggerInterface`

Responsibilities:
- Validate inputs beyond DTO validation:
  - `from` ≠ `to`.
  - Amount > 0.
- Generate a deterministic **Redis lock key** for the transfer pair.
- Acquire a **Redis distributed lock**.
- Execute the core business logic inside a **database transaction**:
  - Load `from` and `to` accounts with **pessimistic write locks**.
  - Enforce **sufficient funds**.
  - Debit `from`, credit `to`.
  - Persist and flush a `Transfer` entity.
- Release the Redis lock.
- Log the final result.

The core transactional code uses:
```php
$this->em->wrapInTransaction(function () { ... });
```

Concurrency guarantees:
- **Redis lock** – prevents two PHP processes (even on different hosts) from processing transfers involving the same pair of accounts at the same time.
- **DB transaction + row locks** – ensures atomicity and consistency on the database side, and protects against race conditions within a single DB instance.

---

## 4. Redis Integration & Locking Strategy

### 4.1 Redis Client Factory

File: `src/Factory/RedisFactory.php`

Purpose:
- Create and configure a `\Redis` client from the `REDIS_URL` DSN (e.g. `redis://redis:6379`).

Behavior:
- Parses the DSN with `parse_url`.
- Connects to host/port with a small timeout.
- Optionally authenticates if a password is present.

Service wiring (`config/services.yaml`):
```yaml
parameters:
    redis.dsn: '%env(REDIS_URL)%'

services:
    Redis:
        class: \Redis
        factory: ['App\Factory\RedisFactory', 'create']
        arguments: ['%redis.dsn%']
```

This makes a reusable `\Redis` service available to the DI container.

### 4.2 `RedisLockManager`

File: `src/Service/RedisLockManager.php`

Implements a simple, safe **distributed lock**:

- `acquire(string $key): string`
  - Generates a random token (`bin2hex(random_bytes(16))`).
  - Repeatedly tries `SET key token NX PX=ttl` (about 10 seconds) in a loop with backoff.
  - Returns the token if acquired; otherwise throws a `RuntimeException` after timeout.

- `release(string $key, string $token): void`
  - Uses a small **Lua script** to compare the stored token and delete the key only if it matches:
    ```lua
    if redis.call("get", KEYS[1]) == ARGV[1] then
        return redis.call("del", KEYS[1])
    end
    return 0
    ```
  - This avoids race conditions where a lock expires and is acquired by someone else before deletion.

Lock key convention:
- `lock:transfer:{min(accountA, accountB)}:{max(accountA, accountB)}`
- Ensures a single shared key regardless of argument order.

Why Redis:
- Works across **multiple PHP-FPM instances** and machines.
- Low latency and minimal overhead.
- Explicit TTL means locks self-heal even if a process crashes.

---

## 5. HTTP/API Layer

### 5.1 Controllers

Directory: `src/Controller/`

- `DefaultController`
  - Route: `GET /` (name: `homepage`)
  - Returns a simple JSON `{status, message}`.

- `HealthController`
  - Route: `GET /health` (name: `health_check`)
  - Returns `{status: 'OK', message: 'Symfony API Running'}`.

- `TransferController`
  - Route: `POST /api/transfers` (name: `transfer_create`)
  - Accepts JSON:
    ```json
    { "from_account": "ACC-001", "to_account": "ACC-002", "amount": "10.50" }
    ```
  - Flow:
    1. Decode JSON body with error handling.
    2. Map to `TransferRequest` DTO.
    3. Validate DTO (Symfony Validator).
    4. Call `TransferService::transfer`.
    5. Map `TransferResponse` DTO back to JSON.
  - Error responses:
    - 400 Bad Request – validation failure or invalid accounts.
    - 409 Conflict – insufficient funds or lock-related issues.
    - 500 Internal Server Error – unexpected exceptions; logged via `LoggerInterface`.

`config/routes.yaml`:
```yaml
controllers:
    resource: ../src/Controller/
    type: attribute
    trailing_slash_on_root: false
```
This auto-registers all `#[Route]` attributes.

---

## 6. Docker & Environment

### 6.1 PHP-FPM Container

File: `docker/php/Dockerfile`

Key points:
- `FROM php:8.4-fpm-alpine`
- Installs:
  - System tools: `bash`, `git`, `curl`, `icu-dev`, `zip`, etc.
  - PHP extensions: `pdo_mysql`, `intl`, `opcache`, `zip`.
  - `redis` PHP extension via PECL.
- Installs:
  - Composer (`/usr/bin/composer`).
  - Symfony CLI.
- Sets `WORKDIR /var/www/symfony`.
- Copies `php.ini` for runtime configuration.

`php.ini` highlights:
- **Dev-friendly opcache**:
  - `opcache.enable_cli=1`
  - `opcache.validate_timestamps=1`
  - `opcache.revalidate_freq=0`
  - Allows code changes to be reflected without restarting FPM.

### 6.2 docker-compose

File: `docker-compose.yml`

Services:
- `php`:
  - Built from `docker/php/Dockerfile`.
  - Volume: `./symfony:/var/www/symfony`.
  - Environment:
    - `APP_ENV=dev`, `APP_DEBUG=1`.
    - `DATABASE_URL=mysql://root:@mysql:3306/pay`
    - `REDIS_URL=redis://redis:6379`
  - Depends on healthy `mysql` and `redis`.

- `nginx`:
  - Image: `nginx:stable-alpine`.
  - Mounts app code and `docker/nginx/nginx.conf`.
  - Exposes `8081:80`.

- `mysql`:
  - Image: `mysql:8.4`.
  - DB: `pay`, user `root` with empty password, root password `root`.
  - Healthcheck using `mysqladmin ping`.

- `redis`:
  - Image: `redis:7-alpine`.
  - Port `6379:6379`.
  - Healthcheck using `redis-cli ping`.

### 6.3 Orchestration Script

File: `run.sh`

Behavior:
- Cleans existing containers (`docker compose down --remove-orphans` and `docker rm -f symfony_*`).
- Builds/starts stack: `docker compose up -d --build`.
- Waits until MySQL and Redis healthchecks pass.
- Drops you into a bash shell in the PHP container (`docker compose exec php bash`).

Usage:
- Start stack + shell: `./run.sh`
- Later, when stack is already running, just use: `docker compose exec php bash`.

---

## 7. Testing Strategy

### 7.1 Unit Tests

Directory: `tests/Unit/`

- `TransferServiceTest`
  - Mocks:
    - `AccountRepository`, `TransferRepository`, `EntityManagerInterface`, `RedisLockManager`, `LoggerInterface`.
  - Asserts:
    - Correct balances after a transfer.
    - A `Transfer` entity is persisted and flushed.
    - Lock is acquired and released.

Goal:
- Validate core business logic in isolation, without DB or Redis.

### 7.2 Integration Tests

Directory: `tests/Integration/`

- `TransferControllerTest`
  - Uses `WebTestCase` and Symfony kernel.
  - Bootstraps an in-memory / sqlite database (per `phpunit.xml.dist`).
  - Replaces `RedisLockManager` with a no-op implementation for tests.
  - Creates a small schema and seeds a couple of `Account` rows.
  - Calls the `/api/transfers` endpoint and inspects HTTP response.

### 7.3 Test Configuration

File: `phpunit.xml.dist`

Key configuration:
- Bootstraps `vendor/autoload.php`.
- Test suite directory: `tests/`.
- ENV overrides:
  - `APP_ENV=test`
  - `DATABASE_URL=sqlite:///%kernel.project_dir%/var/data_test.sqlite`
  - `REDIS_URL=redis://localhost:6379` (but lock manager overridden in integration test).

Run tests (inside PHP container or on host with PHP and Composer):
```bash
php bin/phpunit
```

---

## 8. Seeding & Local Verification

### 8.1 Seeder Command

File: `src/Command/SeedAccountsCommand.php`

Command:
```bash
php bin/console app:seed:accounts
```

Behavior:
- Creates demo accounts if they do not exist:
  - `ACC-001` – 100,000 cents.
  - `ACC-002` – 50,000 cents.
  - `ACC-003` – 25,000 cents.

### 8.2 Local Manual Tests

From host (after `./run.sh` and inside PHP container, run migrations + seeder):
```bash
php bin/console doctrine:migrations:migrate
php bin/console app:seed:accounts
```

Then, from host:
```bash
curl http://localhost:8081/health

curl -X POST http://localhost:8081/api/transfers \
  -H "Content-Type: application/json" \
  -d '{"from_account":"ACC-001","to_account":"ACC-002","amount":"10.50"}'

  curl -X POST http://localhost:8081/api/accounts \
  -H "Content-Type: application/json" \
  -d '{"account_number":"ACC-1001","initial_balance":"25075"}'

  curl http://localhost:8081/api/accounts

```

Expected:
- `/health` returns `{"status":"OK","message":"Symfony API Running"}`.
- `/api/transfers` returns `201` with transfer reference and `amount_cents: 1050`.

---

## 9. Summary

This pay service is designed around **strong consistency**, **safe concurrency**, and **clear separation of concerns**:
- **Entities & migrations** define a robust, integer-based financial schema.
- **Service + Redis lock + DB transaction** provide safe, concurrent transfers.
- **Controllers + DTOs + validation** give a clean HTTP boundary.
- **Docker + run.sh** make local development and onboarding easy.
- **Tests** ensure that the most critical logic (fund transfers) behaves correctly in isolation and end-to-end.

This can serve as a foundation for a production-grade financial API, with room to add authentication, authorization, additional products (payments, refunds), and observability.


Happy Coding  :) 
Author : Avadhesh