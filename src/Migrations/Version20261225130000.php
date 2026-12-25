<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Staff signs in with an emailed code: no personal passwords, one code per portal, the owner is in the environment.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM user_session');
        $this->addSql("UPDATE app_user SET role = NULL WHERE role = 'owner'");
        $this->addSql('ALTER TABLE app_user DROP password');
        $this->addSql('DELETE FROM login_code');
        $this->addSql('ALTER TABLE login_code ADD portal VARCHAR(20) NOT NULL, DROP attempts, DROP PRIMARY KEY, ADD PRIMARY KEY (email, portal)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM login_code');
        $this->addSql('ALTER TABLE login_code DROP PRIMARY KEY, DROP portal, ADD attempts INT NOT NULL, ADD PRIMARY KEY (email)');
        $this->addSql('ALTER TABLE app_user ADD password VARCHAR(255) DEFAULT NULL');
    }
}
