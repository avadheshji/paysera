<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20251216000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Set default version=1 for accounts.version column';
    }

    public function up(Schema $schema): void
    {
        // MySQL: alter column to have default 1 (keeps NOT NULL)
        $this->addSql('ALTER TABLE accounts ALTER version SET DEFAULT 1');
    }

    public function down(Schema $schema): void
    {
        // revert to no default
        $this->addSql('ALTER TABLE accounts ALTER version DROP DEFAULT');
    }
}

