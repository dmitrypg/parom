<?php

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/** DATE column as a "2026-12-25" string: a calendar day in Moscow without a time zone. */
final class LocalDateType extends Type
{
    public const string NAME = 'local_date';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getDateTypeDeclarationSQL($column);
    }
}
