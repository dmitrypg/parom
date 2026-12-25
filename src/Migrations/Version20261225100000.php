<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Normalizes the data: reference tables, foreign keys, date types. Keeps the existing rows.';
    }

    public function up(Schema $schema): void
    {
        // Reference tables. A new database gets the rows from app:install.
        $this->addSql(<<<'SQL'
            CREATE TABLE direction (id SMALLINT NOT NULL, name VARCHAR(100) NOT NULL, day_limit INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE transport_type (id SMALLINT NOT NULL, name VARCHAR(100) NOT NULL, day_limit INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE notification_template (kind VARCHAR(40) NOT NULL, subject VARCHAR(200) NOT NULL, PRIMARY KEY (kind)) DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_direction (vehicle_id INT NOT NULL, direction_id SMALLINT NOT NULL, INDEX IDX_C9F594E1545317D1 (vehicle_id), INDEX IDX_C9F594E1AF73D997 (direction_id), PRIMARY KEY (vehicle_id, direction_id)) DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO direction SELECT 0, 'Керчь — Тамань', JSON_EXTRACT(direction_limits, '$[0]') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO direction SELECT 1, 'Тамань — Керчь', JSON_EXTRACT(direction_limits, '$[1]') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type SELECT 0, 'Паром', JSON_EXTRACT(transport_limits, '$[0]') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type SELECT 1, 'Электропоезд', JSON_EXTRACT(transport_limits, '$[1]') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type SELECT 2, 'Катер', JSON_EXTRACT(transport_limits, '$[2]') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'ticket', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Билет"')), 'Билет') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'login_code', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Код входа"')), 'Код входа') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'move', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Перенос"')), 'Перенос') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'cancellation', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Отмена"')), 'Отмена') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'vehicle_unavailable', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Транспорт недоступен"')), 'Транспорт недоступен') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'no_show', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Неявка"')), 'Неявка') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'hold_request', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Запрос"')), 'Запрос') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'hold_decision', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Решение"')), 'Решение') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'hold_expired', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Истечение резерва"')), 'Истечение резерва') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'offer', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Предложение"')), 'Предложение') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO notification_template SELECT 'copy', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(subjects, '$."Копия"')), 'Копия') FROM settings
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE settings DROP direction_limits, DROP transport_limits, DROP subjects
            SQL);

        // Directions and transport types become foreign keys, dates and times get their own types.
        $this->addSql(<<<'SQL'
            INSERT INTO vehicle_direction SELECT v.id, d.id FROM vehicle v JOIN direction d ON JSON_CONTAINS(v.directions, CAST(d.id AS JSON))
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle DROP directions, CHANGE transport transport_id SMALLINT NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            DROP INDEX uniq_departure ON departure
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE departure CHANGE direction direction_id SMALLINT NOT NULL, CHANGE transport transport_id SMALLINT NOT NULL, CHANGE service_date service_date DATE NOT NULL, CHANGE departure_time departure_time TIME NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            DROP INDEX UNIQ_4C46003C3E4AD1B366AB212E8E18C094 ON schedule_slot
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_slot CHANGE direction direction_id SMALLINT NOT NULL, CHANGE transport transport_id SMALLINT NOT NULL, CHANGE departure_time departure_time TIME NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE service_day CHANGE service_date service_date DATE NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE limit_rule CHANGE direction direction_id SMALLINT DEFAULT NULL, CHANGE transport transport_id SMALLINT DEFAULT NULL, CHANGE date_from date_from DATE NOT NULL, CHANGE date_to date_to DATE NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_point ADD direction_id SMALLINT NOT NULL, ADD transport_id SMALLINT NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE boarding_point SET direction_id = position DIV 3, transport_id = position MOD 3
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE boarding_point SET position = position + 1 ORDER BY position DESC
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_point CHANGE position id INT AUTO_INCREMENT NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user CHANGE direction direction_id SMALLINT DEFAULT NULL, CHANGE transport transport_id SMALLINT DEFAULT NULL, CHANGE point point_id INT DEFAULT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE app_user SET point_id = point_id + 1
            SQL);

        // Employees are referenced by id instead of email.
        $this->addSql(<<<'SQL'
            ALTER TABLE ticket ADD issuer_id INT DEFAULT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE ticket t JOIN app_user u ON u.email = t.issuer SET t.issuer_id = u.id
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE ticket DROP issuer
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE seat_hold ADD employee_id INT DEFAULT NULL, ADD decided_by_id INT DEFAULT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE seat_hold h JOIN app_user u ON u.email = h.actor SET h.employee_id = u.id
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE seat_hold h JOIN app_user u ON u.email = h.decided_by SET h.decided_by_id = u.id
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE seat_hold DROP actor, DROP decided_by, CHANGE employee_id employee_id INT NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_event ADD employee_id INT DEFAULT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE boarding_event e JOIN app_user u ON u.email = e.actor SET e.employee_id = u.id
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE boarding_event SET kind = IF(kind = 'Посадка', 'boarded', 'no_show')
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_event DROP actor, CHANGE employee_id employee_id INT NOT NULL
            SQL);

        // Notifications, consents and schedule templates.
        $this->addSql(<<<'SQL'
            ALTER TABLE notification ADD departure_id INT DEFAULT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE notification n JOIN departure d ON n.departure_key = CONCAT_WS('|', d.service_date, d.direction_id, d.transport_id, TIME_FORMAT(d.departure_time, '%H:%i')) SET n.departure_id = d.id
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE notification SET kind = CASE kind WHEN 'Билет' THEN 'ticket' WHEN 'Код входа' THEN 'login_code' WHEN 'Перенос' THEN 'move' WHEN 'Отмена' THEN 'cancellation' WHEN 'Транспорт недоступен' THEN 'vehicle_unavailable' WHEN 'Неявка' THEN 'no_show' WHEN 'Запрос' THEN 'hold_request' WHEN 'Решение' THEN 'hold_decision' WHEN 'Истечение резерва' THEN 'hold_expired' WHEN 'Предложение' THEN 'offer' WHEN 'Копия' THEN 'copy' ELSE kind END, state = CASE state WHEN 'Ожидает' THEN 'pending' WHEN 'Отправлено' THEN 'sent' WHEN 'Ошибка' THEN 'failed' WHEN 'Неактуально' THEN 'skipped' ELSE state END
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE notification DROP departure_key
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE consent ADD terms_version INT DEFAULT 1 NOT NULL, ADD policy_version INT DEFAULT 1 NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE consent SET terms_version = SUBSTRING_INDEX(version, ',', 1), policy_version = SUBSTRING_INDEX(version, ',', -1)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE consent DROP version, CHANGE terms_version terms_version INT NOT NULL, CHANGE policy_version policy_version INT NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            DELETE t FROM schedule_template t LEFT JOIN vehicle v ON v.code = JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.bus')) WHERE v.id IS NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_template ADD vehicle_id INT DEFAULT NULL, ADD weekdays JSON DEFAULT NULL, ADD times JSON DEFAULT NULL, ADD capacity INT DEFAULT 0 NOT NULL, ADD seat_limit INT DEFAULT 0 NOT NULL, ADD staff_quota INT DEFAULT 0 NOT NULL, ADD close_minutes INT DEFAULT 0 NOT NULL, ADD release_minutes INT DEFAULT 0 NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE schedule_template t JOIN vehicle v ON v.code = JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.bus')) SET t.vehicle_id = v.id, t.weekdays = CAST(REPLACE(JSON_EXTRACT(t.form_values, '$.days'), '"', '') AS JSON), t.times = CAST(CONCAT('["', REGEXP_REPLACE(TRIM(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.times'))), '[,; ]+', '","'), '"]') AS JSON), t.capacity = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.cap')), ''), '0') AS UNSIGNED), t.seat_limit = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.limit')), ''), '0') AS UNSIGNED), t.staff_quota = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.quota')), ''), '0') AS UNSIGNED), t.close_minutes = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.close')), ''), '0') AS UNSIGNED), t.release_minutes = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.form_values, '$.release')), ''), '0') AS UNSIGNED)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_template DROP form_values, CHANGE vehicle_id vehicle_id INT NOT NULL, CHANGE weekdays weekdays JSON NOT NULL, CHANGE times times JSON NOT NULL, CHANGE capacity capacity INT NOT NULL, CHANGE seat_limit seat_limit INT NOT NULL, CHANGE staff_quota staff_quota INT NOT NULL, CHANGE close_minutes close_minutes INT NOT NULL, CHANGE release_minutes release_minutes INT NOT NULL
            SQL);

        // Keys.
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_45E9C671AF73D997 ON departure (direction_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_45E9C6719909C13F ON departure (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_departure ON departure (service_date, direction_id, transport_id, departure_time)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_2B8BF6B5545317D1 ON schedule_template (vehicle_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_97A0ADA3BB9D6FEE ON ticket (issuer_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_88BDF3E9AF73D997 ON app_user (direction_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_88BDF3E99909C13F ON app_user (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_88BDF3E9C028CEA2 ON app_user (point_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_23DAE2F28C03F15C ON boarding_event (employee_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_8E93C7E68C03F15C ON seat_hold (employee_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_8E93C7E6E26B496B ON seat_hold (decided_by_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_C03D6336AF73D997 ON limit_rule (direction_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_C03D63369909C13F ON limit_rule (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_4C46003CAF73D9979909C13F8E18C094 ON schedule_slot (direction_id, transport_id, departure_time)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_4C46003CAF73D997 ON schedule_slot (direction_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_4C46003C9909C13F ON schedule_slot (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_BF5476CA7704ED06 ON notification (departure_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1B80E4869909C13F ON vehicle (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_AFD11B71AF73D9979909C13F ON boarding_point (direction_id, transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_AFD11B71AF73D997 ON boarding_point (direction_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_AFD11B719909C13F ON boarding_point (transport_id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_direction ADD CONSTRAINT FK_C9F594E1545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_direction ADD CONSTRAINT FK_C9F594E1AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE departure ADD CONSTRAINT FK_45E9C671AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE departure ADD CONSTRAINT FK_45E9C6719909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_template ADD CONSTRAINT FK_2B8BF6B5545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA3BB9D6FEE FOREIGN KEY (issuer_id) REFERENCES app_user (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E99909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9C028CEA2 FOREIGN KEY (point_id) REFERENCES boarding_point (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_event ADD CONSTRAINT FK_23DAE2F28C03F15C FOREIGN KEY (employee_id) REFERENCES app_user (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE seat_hold ADD CONSTRAINT FK_8E93C7E68C03F15C FOREIGN KEY (employee_id) REFERENCES app_user (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE seat_hold ADD CONSTRAINT FK_8E93C7E6E26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE limit_rule ADD CONSTRAINT FK_C03D6336AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE limit_rule ADD CONSTRAINT FK_C03D63369909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_slot ADD CONSTRAINT FK_4C46003CAF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE schedule_slot ADD CONSTRAINT FK_4C46003C9909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA7704ED06 FOREIGN KEY (departure_id) REFERENCES departure (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle ADD CONSTRAINT FK_1B80E4869909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_point ADD CONSTRAINT FK_AFD11B71AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE boarding_point ADD CONSTRAINT FK_AFD11B719909C13F FOREIGN KEY (transport_id) REFERENCES transport_type (id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
