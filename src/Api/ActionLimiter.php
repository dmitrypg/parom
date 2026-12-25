<?php

namespace App\Api;

use App\Exception\ApiException;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\HttpFoundation\Request;

/** Limits requests per IP address. Both APIs share the counters. */
final readonly class ActionLimiter
{
    public const string MESSAGE = 'Слишком много запросов. Подождите минуту.';

    public function __construct(
        #[AutowireLocator([
            'default' => new Autowire(service: 'limiter.api'),
            'book' => new Autowire(service: 'limiter.api_book'),
            'challenge' => new Autowire(service: 'limiter.api_challenge'),
            'code' => new Autowire(service: 'limiter.api_code'),
            'verify' => new Autowire(service: 'limiter.api_verify'),
            'password' => new Autowire(service: 'limiter.api_password'),
        ])]
        private ContainerInterface $limiters,
    ) {
    }

    public function consume(Request $request, string $action): void
    {
        $limiter = $this->limiters->get($this->limiters->has($action) ? $action : 'default');
        ApiException::unless($limiter->create($request->getClientIp().'|'.$action)->consume()->isAccepted(), self::MESSAGE);
    }
}
