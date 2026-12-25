<?php

namespace App\Controller;

use App\Api\ActionLimiter;
use App\Api\ApiHandler;
use App\Api\Payload;
use App\Api\ViewBuilder;
use App\Domain\Actor;
use App\Domain\Portal;
use App\Entity\Client;
use App\Entity\User;
use App\Exception\ApiException;
use App\Security\ActorProvider;
use App\Security\TestVisitor;
use App\Service\Authentication;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class TripApiController
{
    private const int MAX_BODY = 400_000;

    public function __construct(
        private ApiHandler $handler,
        private ViewBuilder $view,
        private LoggerInterface $logger,
        private ActionLimiter $limiter,
        private ActorProvider $actors,
        private Authentication $authentication,
        private TestVisitor $visitor,
    ) {
    }

    #[Route('/trip-api', methods: 'POST')]
    #[Route('/staff/trip-api', methods: 'POST')]
    #[Route('/admin/trip-api', methods: 'POST')]
    public function __invoke(Request $request, #[CurrentUser] User|Client|null $user): JsonResponse
    {
        try {
            return $this->respond($request, $user ? $this->actors->create($user) : Actor::create(Portal::fromPath($request->getPathInfo())));
        } catch (ApiException $e) {
            return new JsonResponse(['error' => $e->getMessage()], JsonResponse::HTTP_CONFLICT);
        } catch (\Throwable $e) {
            $this->logger->error('Trip API failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return new JsonResponse(['error' => 'Ошибка сервера. Повторите запрос.'], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function respond(Request $request, Actor $actor): JsonResponse
    {
        $this->assertSameOrigin($request);
        ApiException::unless(\strlen($request->getContent()) <= self::MAX_BODY, 'Запрос слишком большой');
        $data = Payload::fromJson($request->getContent());
        $action = $data->string('a', 20);
        ApiException::unless(ApiHandler::isAllowed($actor->portal, $action));
        $this->limiter->consume($request, $action);

        $testEmail = Portal::Passenger === $actor->portal ? $this->visitor->email($request) : null;
        if ($testEmail) {
            $data = $data->with(['email' => $actor->email ?? $testEmail]);
        }
        $cookie = $actor->portal->cookie();
        $result = $this->handler->handle($action, $data, $actor, $request->cookies->get($cookie));
        $response = new JsonResponse($result->data + ($result->withView ? $this->view->build($actor, $data) : []) + ($testEmail ? ['testEmail' => $actor->email ?? $testEmail] : []));
        if ($testEmail && 'read' === $action) {
            $response->headers->setCookie($this->visitor->cookie($request));
        }
        if ($result->account || $result->loggedOut) {
            $response->headers->setCookie(Cookie::create(
                $cookie,
                $result->account ? $this->authentication->openSession($result->account, $actor->portal) : '',
                $result->account ? time() + Authentication::SESSION_SECONDS : 1,
                $actor->portal->path(),
                secure: $request->isSecure(),
            ));
        }

        return $response;
    }

    /** Protection from cross-site requests, together with SameSite cookies. */
    private function assertSameOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin');
        ApiException::unless(
            'json' === $request->getContentTypeFormat()
            && 'cross-site' !== $request->headers->get('Sec-Fetch-Site')
            && (null === $origin || $origin === $request->getSchemeAndHttpHost()),
            'Недопустимый запрос',
        );
    }
}
