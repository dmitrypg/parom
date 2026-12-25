<?php

namespace App\Service;

use App\Entity\Settings;
use App\Exception\ApiException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\TransactionIsolationLevel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Two kinds of transactions protect seat limits:
 *
 *  - shared(): bookings, boarding, holds. Operations on different dates run in parallel.
 *    Operations on one date wait for each other, because the limits are set per date.
 *  - exclusive(): changes of schedule, vehicles and limits. Nothing else runs at the same time.
 *
 * READ COMMITTED is required: after waiting for a lock the code must read what the previous transaction saved.
 */
final readonly class Transaction
{
    private const int ATTEMPTS = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private ManagerRegistry $registry,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): list<string|null> $dates    dates to lock, called after the schedule is protected from changes
     * @param callable(): T                 $callback
     *
     * @return T
     */
    public function shared(callable $dates, callable $callback): mixed
    {
        return $this->run('SHARE', $callback, true, $dates);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function exclusive(callable $callback, bool $commit = true): mixed
    {
        return $this->run('UPDATE', $callback, $commit);
    }

    private function run(string $mode, callable $callback, bool $commit, ?callable $dates = null): mixed
    {
        for ($attempt = 1;; ++$attempt) {
            $connection = $this->em->getConnection();
            $connection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);
            $connection->beginTransaction();
            try {
                $this->em->clear();
                ApiException::unless(
                    false !== $connection->fetchOne("SELECT id FROM settings WHERE id = ? FOR $mode", [Settings::ID]),
                    'Сервис не настроен. Выполните app:install',
                );
                $locked = array_unique(array_filter($dates ? $dates() : []));
                sort($locked);
                foreach ($locked as $date) {
                    // The update clause takes the exclusive lock at once. INSERT IGNORE takes a shared one and causes deadlocks.
                    $connection->executeStatement(
                        'INSERT INTO service_day (service_date) VALUES (?) ON DUPLICATE KEY UPDATE service_date = service_date',
                        [$date],
                    );
                }
                $result = $callback();
                $this->em->flush();
                $commit ? $connection->commit() : $connection->rollBack();
                if (!$commit) {
                    $this->em->clear();
                }

                return $result;
            } catch (\Throwable $e) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                if ($this->em->isOpen()) {
                    $this->em->clear();
                } else {
                    $this->registry->resetManager();
                }
                if (!$e instanceof RetryableException || $attempt >= self::ATTEMPTS) {
                    throw $e;
                }
                usleep(random_int(10_000, 60_000));
            }
        }
    }
}
