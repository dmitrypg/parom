<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225180200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Removes the old columns with texts of the site.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP phone, DROP hours, DROP steps');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore the database from the backup.');
    }

    /** MySQL commits each DDL statement at once. */
    public function isTransactional(): bool
    {
        return false;
    }
}
