<?php

namespace App\Domain;

final class Moscow
{
    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Moscow');
    }

    public static function today(int $plusDays = 0): string
    {
        return new \DateTimeImmutable('now', self::zone())->modify("$plusDays days")->format('Y-m-d');
    }

    /** @return \DateTimeImmutable the instant in UTC */
    public static function instant(string $date, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable("$date $time", self::zone())->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function isDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed && $parsed->format('Y-m-d') === $date;
    }

    public static function millis(\DateTimeInterface $at): int
    {
        return $at->getTimestamp() * 1000;
    }
}
