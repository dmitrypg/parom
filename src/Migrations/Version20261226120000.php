<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Two tickets of one email per departure, eight per day';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings ADD tickets_per_departure INT DEFAULT 2 NOT NULL');
        $this->addSql('UPDATE settings SET tickets_per_email = 8');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP tickets_per_departure');
        $this->addSql('UPDATE settings SET tickets_per_email = 5');
    }
}
