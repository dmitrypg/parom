<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226132100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ferry, electric train and boat transport types';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type (id, name, slug, icon, day_limit)
            SELECT 1, 'Паром', 'parom', 'parom.svg', 500
            WHERE NOT EXISTS (SELECT 1 FROM transport_type WHERE id = 1 OR slug = 'parom')
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type (id, name, slug, icon, day_limit)
            SELECT 2, 'Электропоезд', 'elektropoezd', 'elektropoezd.svg', 500
            WHERE NOT EXISTS (SELECT 1 FROM transport_type WHERE id = 2 OR slug = 'elektropoezd')
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO transport_type (id, name, slug, icon, day_limit)
            SELECT 3, 'Катер', 'kater', 'kater.svg', 500
            WHERE NOT EXISTS (SELECT 1 FROM transport_type WHERE id = 3 OR slug = 'kater')
            SQL);
        $this->addSql('SELECT setval(pg_get_serial_sequence(\'transport_type\', \'id\'), COALESCE((SELECT MAX(id) FROM transport_type), 1))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE FROM transport_type t
            WHERE t.slug IN ('parom', 'elektropoezd', 'kater')
              AND NOT EXISTS (SELECT 1 FROM boarding_point WHERE transport_id = t.id)
              AND NOT EXISTS (SELECT 1 FROM departure WHERE transport_id = t.id)
              AND NOT EXISTS (SELECT 1 FROM schedule_slot WHERE transport_id = t.id)
              AND NOT EXISTS (SELECT 1 FROM vehicle WHERE transport_id = t.id)
              AND NOT EXISTS (SELECT 1 FROM limit_rule WHERE transport_id = t.id)
              AND NOT EXISTS (SELECT 1 FROM "user" WHERE transport_id = t.id)
            SQL);
    }
}
