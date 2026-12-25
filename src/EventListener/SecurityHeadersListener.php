<?php

namespace App\EventListener;

use App\Service\Captcha;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener]
final readonly class SecurityHeadersListener
{
    // Photos of boarding points can be on another site, so images allow https.
    private const string CSP = "default-src 'self'; frame-ancestors 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob: https:; object-src 'none'; base-uri 'none'; form-action 'self'";

    private const string SMART_CAPTCHA = 'https://smartcaptcha.cloud.yandex.ru';

    public function __construct(
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
        private Captcha $captcha,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Cache-Control', 'no-store');
        // The debug error page uses inline scripts.
        if (!$this->debug || $event->getResponse()->getStatusCode() < 500) {
            // Swagger UI starts with an inline script.
            $csp = '/api/doc' === $event->getRequest()->getPathInfo() ? str_replace("script-src 'self'", "script-src 'self' 'unsafe-inline'", self::CSP) : self::CSP;
            if (null !== $this->captcha->clientKey()) {
                $csp = str_replace("script-src 'self'", "script-src 'self' ".self::SMART_CAPTCHA, $csp)
                    ."; connect-src 'self' ".self::SMART_CAPTCHA.'; frame-src '.self::SMART_CAPTCHA;
            }
            $headers->set('Content-Security-Policy', $csp);
        }
        if ($this->demo) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
