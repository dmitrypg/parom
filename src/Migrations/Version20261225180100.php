<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225180100 extends AbstractMigration
{
    private const array BLOCKS = [
        ['hero', 'Керчь — Тамань', 'Бронирование мест на рейсы'],
        ['booking_note', '', 'Один билет действует в одну сторону. Места назначаются автоматически.'],
        ['steps', 'Как организована поездка', ''],
        ['boarding', 'Как добраться до точки посадки', ''],
    ];

    public function getDescription(): string
    {
        return 'Moves passengers and texts of the site to the new tables.';
    }

    public function up(Schema $schema): void
    {
        // Everybody signs in again, because a session now belongs to a client or to an employee.
        $this->addSql('DELETE FROM user_session');
        $this->addSql('DELETE FROM login_code');
        $this->addSql('UPDATE user SET token_version = 1');
        $this->addSql("UPDATE user SET role = 'owner' WHERE email IN (?, 'admin@admin.ru')", [mb_strtolower(trim($_ENV['OWNER_EMAIL'] ?? ''))]);

        $this->addSql('INSERT INTO client (email, blocked, token_version, created_at) SELECT email, blocked, 1, created_at FROM user WHERE role IS NULL ORDER BY id');
        $this->addSql('UPDATE ticket SET client_id = (SELECT c.id FROM client c WHERE c.email = ticket.email)');
        // Former employees stay, because tickets, holds and events refer to them.
        $this->addSql('DELETE FROM user WHERE role IS NULL
            AND id NOT IN (SELECT issuer_id FROM ticket WHERE issuer_id IS NOT NULL)
            AND id NOT IN (SELECT employee_id FROM seat_hold)
            AND id NOT IN (SELECT decided_by_id FROM seat_hold WHERE decided_by_id IS NOT NULL)
            AND id NOT IN (SELECT employee_id FROM boarding_event)');

        // An empty database gets the texts from app:install.
        $settings = $this->connection->fetchAssociative('SELECT phone, hours, steps FROM settings');
        if (!$settings) {
            return;
        }
        $this->addSql("UPDATE settings SET site_title = 'Пролив · Керчь — Тамань', site_description = 'Бронирование мест на рейсы Керчь — Тамань', mail_intro = '', mail_signature = ''");
        $this->addSql("INSERT INTO contact (type, title, value, hours, places, position, enabled) VALUES ('phone', 'Справочная', ?, ?, '[\"header\", \"footer\"]', 0, 1)", [$settings['phone'], $settings['hours']]);
        foreach (json_decode($settings['steps'], true) as $i => $text) {
            $this->addSql('INSERT INTO trip_step (text, icon, position, enabled) VALUES (?, ?, ?, 1)', [$text, ['calendar', 'ticket', 'clock', 'scan'][$i % 4], $i]);
        }
        foreach (self::BLOCKS as $block) {
            $this->addSql('INSERT INTO content_block (place, title, text, enabled) VALUES (?, ?, ?, 1)', $block);
        }
        $this->addSql("INSERT INTO notification_template (kind, subject) VALUES ('reminder', 'Напоминание · Пролив')");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore the database from the backup.');
    }
}
