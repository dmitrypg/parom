<?php

// Runs background tasks of App\Service\Maintenance now: php checks/maintenance.php remind expireHolds
use App\Kernel;
use App\Service\Maintenance;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;

chdir(dirname(__DIR__));
require 'vendor/autoload.php';
new Dotenv()->bootEnv('.env');
$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
$bus = $kernel->getContainer()->get('messenger.default_bus');
foreach (array_slice($argv, 1) as $task) {
    $bus->dispatch(new ServiceCallMessage(Maintenance::class, $task));
}
