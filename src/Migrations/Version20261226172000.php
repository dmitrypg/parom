<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226172000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Kerch-Taman and Taman-Kerch directions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO direction (id, name, from_place, to_place, day_limit, prior)
            SELECT 1, 'Керчь — Тамань', 'Керчь', 'Тамань', 300, 0
            WHERE NOT EXISTS (SELECT 1 FROM direction WHERE id = 1 OR (from_place = 'Керчь' AND to_place = 'Тамань'))
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO direction (id, name, from_place, to_place, day_limit, prior)
            SELECT 2, 'Тамань — Керчь', 'Тамань', 'Керчь', 300, 0
            WHERE NOT EXISTS (SELECT 1 FROM direction WHERE id = 2 OR (from_place = 'Тамань' AND to_place = 'Керчь'))
            SQL);
        $this->addSql('SELECT setval(pg_get_serial_sequence(\'direction\', \'id\'), COALESCE((SELECT MAX(id) FROM direction), 1))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE FROM direction d
            WHERE (d.from_place, d.to_place) IN (('Керчь', 'Тамань'), ('Тамань', 'Керчь'))
              AND NOT EXISTS (SELECT 1 FROM boarding_point WHERE direction_id = d.id)
              AND NOT EXISTS (SELECT 1 FROM departure WHERE direction_id = d.id)
              AND NOT EXISTS (SELECT 1 FROM schedule_slot WHERE direction_id = d.id)
              AND NOT EXISTS (SELECT 1 FROM vehicle_direction WHERE direction_id = d.id)
              AND NOT EXISTS (SELECT 1 FROM limit_rule WHERE direction_id = d.id)
              AND NOT EXISTS (SELECT 1 FROM "user" WHERE direction_id = d.id)
            SQL);
    }
}
