<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Limits of letters per email in the settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings ADD moves_per_day INT DEFAULT 5 NOT NULL');
        $this->addSql('ALTER TABLE settings ADD copies_per_day INT DEFAULT 3 NOT NULL');
        $this->addSql('ALTER TABLE settings ADD codes_per_hour INT DEFAULT 5 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP moves_per_day');
        $this->addSql('ALTER TABLE settings DROP copies_per_day');
        $this->addSql('ALTER TABLE settings DROP codes_per_hour');
    }
}
