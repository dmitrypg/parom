<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Only changes rows, so the whole migration is one transaction. */
final class Version20261225170100 extends AbstractMigration
{
    private const array DIRECTION = ['app_user', 'boarding_point', 'departure', 'limit_rule', 'schedule_slot', 'vehicle_direction'];
    private const array TRANSPORT = ['app_user', 'boarding_point', 'departure', 'limit_rule', 'schedule_slot', 'vehicle'];

    public function getDescription(): string
    {
        return 'Directions and transport types are numbered from 1.';
    }

    public function up(Schema $schema): void
    {
        $this->renumber('+ 1', 'DESC');
    }

    public function down(Schema $schema): void
    {
        $this->renumber('- 1', 'ASC');
    }

    /** The order keeps the unique keys free of duplicates while the rows change. */
    private function renumber(string $shift, string $order): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['direction' => self::DIRECTION, 'transport_type' => self::TRANSPORT] as $table => $references) {
            $this->addSql("UPDATE $table SET id = id $shift ORDER BY id $order");
            $column = 'direction' === $table ? 'direction_id' : 'transport_id';
            foreach ($references as $reference) {
                $this->addSql("UPDATE $reference SET $column = $column $shift WHERE $column IS NOT NULL ORDER BY $column $order");
            }
        }
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}
