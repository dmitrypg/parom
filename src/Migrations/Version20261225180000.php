<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clients and employees are in separate tables. Texts of the site have their own tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE announcement (id INT AUTO_INCREMENT NOT NULL, text VARCHAR(500) NOT NULL, starts_at DATETIME DEFAULT NULL, ends_at DATETIME DEFAULT NULL, enabled TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE client (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, blocked TINYINT NOT NULL, token_version INT NOT NULL, last_login_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_C7440455E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contact (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, title VARCHAR(100) NOT NULL, value VARCHAR(200) NOT NULL, hours VARCHAR(200) NOT NULL, places JSON NOT NULL, position INT NOT NULL, enabled TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE content_block (enabled TINYINT NOT NULL, place VARCHAR(20) NOT NULL, title VARCHAR(200) NOT NULL, text VARCHAR(1000) NOT NULL, PRIMARY KEY (place)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE faq_item (id INT AUTO_INCREMENT NOT NULL, question VARCHAR(300) NOT NULL, answer VARCHAR(2000) NOT NULL, position INT NOT NULL, enabled TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE trip_step (id INT AUTO_INCREMENT NOT NULL, text VARCHAR(300) NOT NULL, icon VARCHAR(20) NOT NULL, position INT NOT NULL, enabled TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('RENAME TABLE app_user TO user');
        $this->addSql('ALTER TABLE user ADD password_hash VARCHAR(255) DEFAULT NULL, ADD failed_logins INT NOT NULL, ADD locked_until DATETIME DEFAULT NULL, ADD last_login_at DATETIME DEFAULT NULL, ADD token_version INT NOT NULL');
        $this->addSql('ALTER TABLE user RENAME INDEX uniq_88bdf3e9e7927c74 TO UNIQ_8D93D649E7927C74');
        $this->addSql('ALTER TABLE user RENAME INDEX idx_88bdf3e9af73d997 TO IDX_8D93D649AF73D997');
        $this->addSql('ALTER TABLE user RENAME INDEX idx_88bdf3e99909c13f TO IDX_8D93D6499909C13F');
        $this->addSql('ALTER TABLE user RENAME INDEX idx_88bdf3e9c028cea2 TO IDX_8D93D649C028CEA2');
        $this->addSql('ALTER TABLE user RENAME INDEX idx_88bdf3e97704ed06 TO IDX_8D93D6497704ED06');
        $this->addSql('ALTER TABLE consent ADD employee_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE consent ADD CONSTRAINT FK_631208108C03F15C FOREIGN KEY (employee_id) REFERENCES user (id)');
        $this->addSql('CREATE INDEX IDX_631208108C03F15C ON consent (employee_id)');
        $this->addSql('ALTER TABLE login_code ADD attempts INT NOT NULL');
        $this->addSql('ALTER TABLE settings ADD site_title VARCHAR(200) NOT NULL, ADD site_description VARCHAR(300) NOT NULL, ADD mail_intro VARCHAR(1000) NOT NULL, ADD mail_signature VARCHAR(1000) NOT NULL');
        $this->addSql('ALTER TABLE ticket ADD client_id INT DEFAULT NULL, CHANGE email email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA319EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_97A0ADA319EB6921 ON ticket (client_id)');
        $this->addSql('ALTER TABLE user_session ADD client_id INT DEFAULT NULL, CHANGE user_id user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE user_session ADD CONSTRAINT FK_8849CBDE19EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_8849CBDE19EB6921 ON user_session (client_id)');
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
