<?php

namespace App\Rest;

use App\Api\ActionLimiter;
use App\Api\ActionResult;
use App\Api\ApiHandler;
use App\Api\Payload;
use App\Domain\Actor;
use App\Entity\Departure;
use App\Exception\ApiException;
use App\Security\ActorProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

/** Runs REST operations with the same rules, locks and audit as the interface. */
final readonly class Gateway
{
    public function __construct(
        private RequestStack $requests,
        private Security $security,
        private ApiHandler $handler,
        private ActionLimiter $limiter,
        private ActorProvider $actors,
        private EntityManagerInterface $em,
    ) {
    }

    public function actor(): Actor
    {
        return $this->actors->create($this->security->getUser());
    }

    public function user(): Actor
    {
        $actor = $this->actor();

        return $actor->email ? $actor : throw new UnauthorizedHttpException('Bearer', 'Войдите заново');
    }

    public function employee(): Actor
    {
        $actor = $this->user();

        return $actor->isEmployee() ? $actor : throw new AccessDeniedHttpException(ApiException::DENIED);
    }

    /** @param array<string, mixed> $data payload of the action, see ApiHandler */
    public function run(Actor $actor, string $action, array $data = []): ActionResult
    {
        if (!ApiHandler::isAllowed($actor->portal, $action)) {
            throw new AccessDeniedHttpException(ApiException::DENIED);
        }
        $this->limiter->consume($this->request(), $action);
        $key = $this->request()->headers->get('Idempotency-Key') ?? Uuid::v4()->toRfc4122();

        return $this->handler->handle($action, new Payload($data + ['req' => $key, 'request' => $key]), $actor, null);
    }

    public function departureKey(int $id): string
    {
        return $this->em->find(Departure::class, $id)?->key() ?? throw new NotFoundHttpException('Рейс не найден');
    }

    private function request(): Request
    {
        return $this->requests->getCurrentRequest() ?? throw new \LogicException('No request.');
    }
}
