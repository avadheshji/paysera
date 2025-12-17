#!/usr/bin/env bash
set -euo pipefail

COMPOSE="docker compose"
PHP_SERVICE="php"
MYSQL_SERVICE="mysql"
REDIS_SERVICE="redis"
MYSQL_ROOT_PASSWORD="root"

info() { printf "==> %s\n" "$*"; }

start_stack() {
  clean_containers
  info "Starting containers (build if needed)..."
  $COMPOSE up -d --build
}

clean_containers() {
  info "Stopping/removing any existing stack containers..."
  $COMPOSE down --remove-orphans || true
  docker rm -f symfony_php symfony_nginx symfony_mysql symfony_redis >/dev/null 2>&1 || true
}

wait_for_service() {
  local service="$1"
  shift
  local check_cmd="$*"
  local retries=40
  local delay=2

  info "Waiting for ${service} to be healthy..."
  for _ in $(seq 1 "${retries}"); do
    if $COMPOSE exec -T "${service}" sh -c "${check_cmd}" >/dev/null 2>&1; then
      info "${service} is ready."
      return 0
    fi
    sleep "${delay}"
  done

  echo "Timed out waiting for ${service}. Check container logs." >&2
  exit 1
}

drop_into_shell() {
  info "Dropping into bash inside the PHP/Symfony container..."
  exec $COMPOSE exec "${PHP_SERVICE}" bash
}

main() {
  start_stack

  wait_for_service "${MYSQL_SERVICE}" "mysqladmin ping -h 127.0.0.1 -uroot -p${MYSQL_ROOT_PASSWORD}"
  wait_for_service "${REDIS_SERVICE}" "redis-cli ping"

  drop_into_shell
}

main "$@"
