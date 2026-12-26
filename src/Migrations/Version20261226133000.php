<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226133000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Visibility flag for transport types';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE transport_type ADD visible BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE transport_type ALTER visible DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE transport_type DROP visible');
    }
}
