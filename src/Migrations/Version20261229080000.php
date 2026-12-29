<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Phone of the contact center instead of the placeholder';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE contact SET value = '+7 (800) 222-50-81' WHERE type = 'phone' AND value = '+7 (000) 000-00-00'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE contact SET value = '+7 (000) 000-00-00' WHERE type = 'phone' AND value = '+7 (800) 222-50-81'");
    }
}
