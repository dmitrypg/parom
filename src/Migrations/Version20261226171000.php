<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226171000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Priority of directions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE direction ADD prior INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE direction ALTER prior DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE direction DROP prior');
    }
}
