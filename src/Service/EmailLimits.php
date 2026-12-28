<?php

namespace App\Service;

use App\Exception\ApiException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Limits of letters per email. An administrator changes the numbers in the settings,
 * so the limiters are created here and not in the configuration.
 */
final readonly class EmailLimits
{
    public function __construct(
        private SettingsProvider $settings,
        #[Autowire(service: 'cache.rate_limiter')]
        private CacheItemPoolInterface $cache,
        private LockFactory $locks,
    ) {
    }

    public function countLoginCode(string $email): void
    {
        $limit = $this->settings->get()->codesPerHour;
        ApiException::unless($this->accepts('login_code_email', $email, $limit, '1 hour'), "Предел писем с кодом на одну почту: $limit в час. Повторите позже.");
    }

    public function countMove(string $email): void
    {
        $limit = $this->settings->get()->movesPerDay;
        ApiException::unless($this->accepts('ticket_move', $email, $limit, '1 day'), "Предел переносов на одну почту: $limit в сутки. Попробуйте завтра.");
    }

    public function countCopy(string $email): void
    {
        $limit = $this->settings->get()->copiesPerDay;
        ApiException::unless($this->accepts('ticket_copy', $email, $limit, '1 day'), "Предел копий билетов на одну почту: $limit в сутки. Билет есть в разделе «Мои билеты».");
    }

    private function accepts(string $id, string $email, int $limit, string $interval): bool
    {
        $config = ['id' => $id, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => $interval];

        return new RateLimiterFactory($config, new CacheStorage($this->cache), $this->locks)->create($email)->consume()->isAccepted();
    }
}
