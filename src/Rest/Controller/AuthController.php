<?php

namespace App\Rest\Controller;

use App\Domain\Actor;
use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use App\Domain\Right;
use App\Entity\Client;
use App\Rest\Gateway;
use App\Rest\Input\CodeLogin;
use App\Rest\Input\CodeRequest;
use App\Rest\Output\CaptchaView;
use App\Rest\Output\CodeSentView;
use App\Rest\Output\ErrorView;
use App\Rest\Output\MeView;
use App\Rest\Output\SessionView;
use App\Service\Authentication;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1')]
#[OA\Tag(name: 'Вход', description: 'Клиент входит по коду из письма. Токен действует час')]
#[OA\Response(response: 401, description: 'Нужен вход', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 403, description: 'Нет доступа', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly Gateway $gateway,
        private readonly Authentication $authentication,
    ) {
    }

    #[Route('/captcha', methods: 'POST')]
    #[OA\Post(summary: 'Получить картинку с кодом')]
    #[OA\Response(response: 201, description: 'Картинка действует 5 минут, даётся одна попытка', content: new Model(type: CaptchaView::class))]
    #[Security(name: null)]
    public function captcha(): JsonResponse
    {
        $result = $this->gateway->run(Actor::create(Portal::Passenger), 'challenge', ['purpose' => CaptchaPurpose::Code->value]);

        return $this->json(new CaptchaView($result->data['challenge']['id'], $result->data['challenge']['src'], $result->data['challenge']['key']), 201);
    }

    #[Route('/auth/code', methods: 'POST')]
    #[OA\Post(summary: 'Отправить клиенту код входа', description: 'Не больше 5 писем в час на одну почту. После 5 ошибок код перестаёт действовать')]
    #[OA\Response(response: 200, description: 'Код отправлен', content: new Model(type: CodeSentView::class))]
    #[Security(name: null)]
    public function requestCode(#[MapRequestPayload] CodeRequest $input): JsonResponse
    {
        $result = $this->gateway->run(Actor::create(Portal::Passenger), 'code', [
            'email' => $input->email,
            'captcha' => ['id' => $input->captcha->id, 'answer' => $input->captcha->answer],
        ] + ($input->consent?->toPayload() ?? []));

        return $this->json(new CodeSentView($result->data['code'] ?? null));
    }

    #[Route('/auth/code/login', methods: 'POST')]
    #[OA\Post(summary: 'Войти по коду')]
    #[OA\Response(response: 200, description: 'Сеанс', content: new Model(type: SessionView::class))]
    #[Security(name: null)]
    public function loginByCode(#[MapRequestPayload] CodeLogin $input): JsonResponse
    {
        $result = $this->gateway->run(Actor::create(Portal::Passenger), 'verify', ['email' => $input->email, 'code' => $input->code]);

        return $this->session($result->account);
    }

    #[Route('/auth/session', methods: 'GET')]
    #[OA\Get(summary: 'Кто вошёл')]
    #[OA\Response(response: 200, description: 'Текущий сеанс', content: new Model(type: MeView::class))]
    public function me(): JsonResponse
    {
        $actor = $this->gateway->user();

        return $this->json(new MeView($actor->email, $actor->portal, $actor->role, array_map(Right::from(...), $actor->rights())));
    }

    #[Route('/auth/session', methods: 'DELETE')]
    #[OA\Delete(summary: 'Выйти', description: 'Все выданные токены перестают действовать')]
    #[OA\Response(response: 204, description: 'Сеанс завершён')]
    public function logout(#[CurrentUser] Client $account): JsonResponse
    {
        $this->authentication->revokeTokens($account);

        return $this->json(null, 204);
    }

    private function session(Client $account): JsonResponse
    {
        return $this->json(new SessionView($this->authentication->issueToken($account), Authentication::SESSION_SECONDS));
    }
}
