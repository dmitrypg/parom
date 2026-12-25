<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261224195259 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, role VARCHAR(20) DEFAULT NULL, password VARCHAR(255) DEFAULT NULL, blocked TINYINT NOT NULL, rights JSON NOT NULL, direction SMALLINT DEFAULT NULL, transport SMALLINT DEFAULT NULL, point SMALLINT DEFAULT NULL, created_at DATETIME NOT NULL, departure_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), INDEX IDX_88BDF3E97704ED06 (departure_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE audit_log (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, actor VARCHAR(180) NOT NULL, action VARCHAR(30) NOT NULL, object VARCHAR(200) NOT NULL, details VARCHAR(500) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE boarding_event (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, kind VARCHAR(20) NOT NULL, passengers INT NOT NULL, actor VARCHAR(180) NOT NULL, ticket_id INT NOT NULL, INDEX IDX_23DAE2F2700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE boarding_point (position INT NOT NULL, name VARCHAR(200) NOT NULL, address VARCHAR(300) NOT NULL, directions VARCHAR(1000) NOT NULL, parking VARCHAR(300) NOT NULL, parking_hours VARCHAR(300) NOT NULL, distance VARCHAR(100) NOT NULL, entrance VARCHAR(1000) NOT NULL, photo VARCHAR(1000) NOT NULL, parking_photo VARCHAR(1000) NOT NULL, PRIMARY KEY (position)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE captcha_challenge (id VARCHAR(36) NOT NULL, portal VARCHAR(20) NOT NULL, purpose VARCHAR(20) NOT NULL, answer VARCHAR(10) NOT NULL, expires_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE consent (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, email VARCHAR(180) NOT NULL, version VARCHAR(50) NOT NULL, INDEX IDX_63120810E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE departure (id INT AUTO_INCREMENT NOT NULL, service_date VARCHAR(10) NOT NULL, direction SMALLINT NOT NULL, transport SMALLINT NOT NULL, departure_time VARCHAR(5) NOT NULL, departs_at DATETIME NOT NULL, slot_key VARCHAR(30) DEFAULT NULL, status VARCHAR(20) NOT NULL, capacity INT DEFAULT NULL, seat_limit INT NOT NULL, staff_quota INT DEFAULT NULL, close_minutes INT DEFAULT NULL, release_minutes INT DEFAULT NULL, vehicle_id INT NOT NULL, UNIQUE INDEX UNIQ_45E9C67118A4F944 (slot_key), INDEX IDX_45E9C671545317D1D3BFBDAF (vehicle_id, departs_at), UNIQUE INDEX uniq_departure (service_date, direction, transport, departure_time), INDEX IDX_45E9C671545317D1 (vehicle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE limit_rule (id VARCHAR(36) NOT NULL, date_from VARCHAR(10) NOT NULL, date_to VARCHAR(10) NOT NULL, direction SMALLINT DEFAULT NULL, transport SMALLINT DEFAULT NULL, seat_limit INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE login_code (email VARCHAR(180) NOT NULL, code_hash VARCHAR(64) NOT NULL, attempts INT NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (email)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE notification (id VARCHAR(36) NOT NULL, recipient VARCHAR(180) NOT NULL, kind VARCHAR(40) NOT NULL, subject VARCHAR(200) NOT NULL, departure_key VARCHAR(30) NOT NULL, info VARCHAR(500) NOT NULL, state VARCHAR(20) NOT NULL, tries INT NOT NULL, created_at DATETIME NOT NULL, ticket_id INT DEFAULT NULL, INDEX IDX_BF5476CA8B8E8428 (created_at), INDEX IDX_BF5476CA700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE occupied_seat (seat INT NOT NULL, departure_id INT NOT NULL, ticket_id INT NOT NULL, INDEX IDX_73DAAEDF7704ED06 (departure_id), INDEX IDX_73DAAEDF700047D2 (ticket_id), PRIMARY KEY (departure_id, seat)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE processed_operation (hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_CC7626248B8E8428 (created_at), PRIMARY KEY (hash)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE schedule_slot (id INT AUTO_INCREMENT NOT NULL, direction SMALLINT NOT NULL, transport SMALLINT NOT NULL, departure_time VARCHAR(5) NOT NULL, seat_limit INT NOT NULL, vehicle_id INT NOT NULL, UNIQUE INDEX UNIQ_4C46003C3E4AD1B366AB212E8E18C094 (direction, transport, departure_time), INDEX IDX_4C46003C545317D1 (vehicle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE schedule_template (id VARCHAR(36) NOT NULL, name VARCHAR(200) NOT NULL, form_values JSON NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seat_hold (id VARCHAR(36) NOT NULL, actor VARCHAR(180) NOT NULL, seats INT NOT NULL, requested INT NOT NULL, spent INT NOT NULL, wanted_until DATETIME NOT NULL, expires_at DATETIME NOT NULL, reason VARCHAR(500) NOT NULL, status VARCHAR(20) NOT NULL, decided_by VARCHAR(180) DEFAULT NULL, created_at DATETIME NOT NULL, departure_id INT NOT NULL, INDEX IDX_8E93C7E67704ED067B00651C (departure_id, status), INDEX IDX_8E93C7E67B00651CF9D83E2 (status, expires_at), INDEX IDX_8E93C7E67704ED06 (departure_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE service_day (service_date VARCHAR(10) NOT NULL, PRIMARY KEY (service_date)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE settings (id INT NOT NULL, phone VARCHAR(100) NOT NULL, hours VARCHAR(200) NOT NULL, day_limit INT NOT NULL, direction_limits JSON NOT NULL, transport_limits JSON NOT NULL, max_group INT NOT NULL, tickets_per_email INT NOT NULL, open_days INT NOT NULL, close_minutes INT NOT NULL, staff_quota INT NOT NULL, release_minutes INT NOT NULL, ticket_title VARCHAR(100) NOT NULL, sources JSON NOT NULL, steps JSON NOT NULL, subjects JSON NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site_document (position INT NOT NULL, name VARCHAR(200) NOT NULL, url VARCHAR(200) NOT NULL, version INT NOT NULL, content MEDIUMBLOB DEFAULT NULL, PRIMARY KEY (position)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ticket (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(13) NOT NULL, token VARCHAR(36) NOT NULL, request_id VARCHAR(36) NOT NULL, email VARCHAR(180) NOT NULL, passengers INT NOT NULL, seats JSON NOT NULL, boarded INT NOT NULL, absent INT NOT NULL, status VARCHAR(20) NOT NULL, issuer VARCHAR(180) DEFAULT NULL, source VARCHAR(60) NOT NULL, created_at DATETIME NOT NULL, departure_id INT NOT NULL, hold_id VARCHAR(36) DEFAULT NULL, offer_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_97A0ADA396901F54 (number), UNIQUE INDEX UNIQ_97A0ADA35F37A13B (token), UNIQUE INDEX UNIQ_97A0ADA3427EB8A5 (request_id), INDEX IDX_97A0ADA37704ED067B00651C (departure_id, status), INDEX IDX_97A0ADA3E7927C74 (email), INDEX IDX_97A0ADA37704ED06 (departure_id), INDEX IDX_97A0ADA3AD118649 (hold_id), INDEX IDX_97A0ADA353C674EE (offer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_session (token_hash VARCHAR(64) NOT NULL, portal VARCHAR(20) NOT NULL, expires_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_8849CBDEF9D83E2 (expires_at), INDEX IDX_8849CBDEA76ED395 (user_id), PRIMARY KEY (token_hash)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE vehicle (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(36) NOT NULL, name VARCHAR(100) NOT NULL, transport SMALLINT NOT NULL, capacity INT NOT NULL, directions JSON NOT NULL, duration_minutes INT NOT NULL, prep_minutes INT NOT NULL, day_limit INT NOT NULL, paused TINYINT NOT NULL, UNIQUE INDEX UNIQ_1B80E48677153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E97704ED06 FOREIGN KEY (departure_id) REFERENCES departure (id)');
        $this->addSql('ALTER TABLE boarding_event ADD CONSTRAINT FK_23DAE2F2700047D2 FOREIGN KEY (ticket_id) REFERENCES ticket (id)');
        $this->addSql('ALTER TABLE departure ADD CONSTRAINT FK_45E9C671545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA700047D2 FOREIGN KEY (ticket_id) REFERENCES ticket (id)');
        $this->addSql('ALTER TABLE occupied_seat ADD CONSTRAINT FK_73DAAEDF7704ED06 FOREIGN KEY (departure_id) REFERENCES departure (id)');
        $this->addSql('ALTER TABLE occupied_seat ADD CONSTRAINT FK_73DAAEDF700047D2 FOREIGN KEY (ticket_id) REFERENCES ticket (id)');
        $this->addSql('ALTER TABLE schedule_slot ADD CONSTRAINT FK_4C46003C545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id)');
        $this->addSql('ALTER TABLE seat_hold ADD CONSTRAINT FK_8E93C7E67704ED06 FOREIGN KEY (departure_id) REFERENCES departure (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA37704ED06 FOREIGN KEY (departure_id) REFERENCES departure (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA3AD118649 FOREIGN KEY (hold_id) REFERENCES seat_hold (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA353C674EE FOREIGN KEY (offer_id) REFERENCES departure (id)');
        $this->addSql('ALTER TABLE user_session ADD CONSTRAINT FK_8849CBDEA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user DROP FOREIGN KEY FK_88BDF3E97704ED06');
        $this->addSql('ALTER TABLE boarding_event DROP FOREIGN KEY FK_23DAE2F2700047D2');
        $this->addSql('ALTER TABLE departure DROP FOREIGN KEY FK_45E9C671545317D1');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA700047D2');
        $this->addSql('ALTER TABLE occupied_seat DROP FOREIGN KEY FK_73DAAEDF7704ED06');
        $this->addSql('ALTER TABLE occupied_seat DROP FOREIGN KEY FK_73DAAEDF700047D2');
        $this->addSql('ALTER TABLE schedule_slot DROP FOREIGN KEY FK_4C46003C545317D1');
        $this->addSql('ALTER TABLE seat_hold DROP FOREIGN KEY FK_8E93C7E67704ED06');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA37704ED06');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA3AD118649');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA353C674EE');
        $this->addSql('ALTER TABLE user_session DROP FOREIGN KEY FK_8849CBDEA76ED395');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE audit_log');
        $this->addSql('DROP TABLE boarding_event');
        $this->addSql('DROP TABLE boarding_point');
        $this->addSql('DROP TABLE captcha_challenge');
        $this->addSql('DROP TABLE consent');
        $this->addSql('DROP TABLE departure');
        $this->addSql('DROP TABLE limit_rule');
        $this->addSql('DROP TABLE login_code');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE occupied_seat');
        $this->addSql('DROP TABLE processed_operation');
        $this->addSql('DROP TABLE schedule_slot');
        $this->addSql('DROP TABLE schedule_template');
        $this->addSql('DROP TABLE seat_hold');
        $this->addSql('DROP TABLE service_day');
        $this->addSql('DROP TABLE settings');
        $this->addSql('DROP TABLE site_document');
        $this->addSql('DROP TABLE ticket');
        $this->addSql('DROP TABLE user_session');
        $this->addSql('DROP TABLE vehicle');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
