<?php

namespace App\Service;

use App\Entity\Settings;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class SettingsProvider
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(): Settings
    {
        return $this->em->find(Settings::class, Settings::ID) ?? throw new ApiException('Сервис не настроен. Выполните app:install');
    }
}
