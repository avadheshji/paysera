<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20251216000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create accounts and transfers tables for fund transfer API';
    }

    public function up(Schema $schema): void
    {
        $accounts = $schema->createTable('accounts');
        $accounts->addColumn('id', 'integer', ['autoincrement' => true]);
        $accounts->addColumn('account_number', 'string', ['length' => 64]);
        $accounts->addColumn('balance', 'integer', ['default' => 0, 'unsigned' => true]);
        $accounts->addColumn('version', 'integer', []);
        $accounts->addColumn('created_at', 'datetime_immutable');
        $accounts->addColumn('updated_at', 'datetime_immutable');
        $accounts->setPrimaryKey(['id']);
        $accounts->addUniqueIndex(['account_number'], 'uniq_account_number');

        $transfers = $schema->createTable('transfers');
        $transfers->addColumn('id', 'integer', ['autoincrement' => true]);
        $transfers->addColumn('reference', 'string', ['length' => 64]);
        $transfers->addColumn('from_account_id', 'integer');
        $transfers->addColumn('to_account_id', 'integer');
        $transfers->addColumn('amount', 'integer');
        $transfers->addColumn('status', 'string', ['length' => 24]);
        $transfers->addColumn('created_at', 'datetime_immutable');
        $transfers->setPrimaryKey(['id']);
        $transfers->addUniqueIndex(['reference'], 'uniq_transfer_reference');
        $transfers->addIndex(['from_account_id']);
        $transfers->addIndex(['to_account_id']);
        $transfers->addForeignKeyConstraint('accounts', ['from_account_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $transfers->addForeignKeyConstraint('accounts', ['to_account_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('transfers');
        $schema->dropTable('accounts');
    }
}

