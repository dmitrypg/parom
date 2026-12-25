<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds both ends of a direction and the icon of a transport type.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE direction ADD from_place VARCHAR(100) DEFAULT '' NOT NULL, ADD to_place VARCHAR(100) DEFAULT '' NOT NULL");
        $this->addSql("ALTER TABLE transport_type ADD icon VARCHAR(20) DEFAULT 'ferry' NOT NULL");
        $this->addSql("UPDATE direction SET from_place = SUBSTRING_INDEX(name, ' — ', 1), to_place = SUBSTRING_INDEX(name, ' — ', -1)");
        // The identifiers still start from 0 here.
        $this->addSql("UPDATE transport_type SET icon = ELT(id + 1, 'ferry', 'train', 'boat')");
        $this->addSql('ALTER TABLE direction ALTER from_place DROP DEFAULT, ALTER to_place DROP DEFAULT');
        $this->addSql('ALTER TABLE transport_type ALTER icon DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE direction DROP from_place, DROP to_place');
        $this->addSql('ALTER TABLE transport_type DROP icon');
    }

    public function isTransactional(): bool
    {
        // MySQL commits after each ALTER TABLE.
        return false;
    }
}
