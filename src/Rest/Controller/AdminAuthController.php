<?php

namespace App\Rest\Controller;

use App\Api\ActionResult;
use App\Domain\Actor;
use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use App\Entity\User;
use App\Rest\Gateway;
use App\Rest\Input\CodeLogin;
use App\Rest\Input\PasswordLogin;
use App\Rest\Output\CaptchaView;
use App\Rest\Output\ErrorView;
use App\Service\Authentication;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/admin/auth')]
#[OA\Tag(name: 'Администратор: вход', description: 'Пароль, затем код из письма. Сеанс хранится в защищённой куке и действует час')]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
final class AdminAuthController extends AbstractController
{
    public function __construct(
        private readonly Gateway $gateway,
        private readonly Authentication $authentication,
    ) {
    }

    #[Route('/captcha', methods: 'POST')]
    #[OA\Post(summary: 'Получить капчу для входа по паролю')]
    #[OA\Response(response: 201, description: 'Капча действует 5 минут, даётся одна попытка', content: new Model(type: CaptchaView::class))]
    #[Security(name: null)]
    public function captcha(): JsonResponse
    {
        $challenge = $this->gateway->run(Actor::create(Portal::Admin), 'challenge', ['purpose' => CaptchaPurpose::Password->value])->data['challenge'];

        return $this->json(new CaptchaView($challenge['id'], $challenge['src'], $challenge['key']), 201);
    }

    #[Route('/password', methods: 'POST')]
    #[OA\Post(summary: 'Проверить пароль и отправить код на почту', description: 'После 5 ошибок вход закрыт на 15 минут')]
    #[OA\Response(response: 200, description: 'next = code: нужен код из письма', content: new OA\JsonContent(properties: [
        new OA\Property(property: 'next', type: 'string', nullable: true, example: 'code'),
        new OA\Property(property: 'code', description: 'Код, только в тестовом режиме без отправки писем', type: 'string', nullable: true),
    ]))]
    #[Security(name: null)]
    public function password(#[MapRequestPayload] PasswordLogin $input, Request $request): JsonResponse
    {
        return $this->respond($request, $this->gateway->run(Actor::create(Portal::Admin), 'password', [
            'email' => $input->email,
            'password' => $input->password,
            'captcha' => ['id' => $input->captcha->id, 'answer' => $input->captcha->answer],
        ]));
    }

    #[Route('/code', methods: 'POST')]
    #[OA\Post(summary: 'Войти по коду из письма')]
    #[OA\Response(response: 200, description: 'Вход выполнен, кука сеанса установлена')]
    #[Security(name: null)]
    public function code(#[MapRequestPayload] CodeLogin $input, Request $request): JsonResponse
    {
        return $this->respond($request, $this->gateway->run(Actor::create(Portal::Admin), 'verify', ['email' => $input->email, 'code' => $input->code]));
    }

    #[Route('/session', methods: 'DELETE')]
    #[OA\Delete(summary: 'Выйти')]
    #[OA\Response(response: 204, description: 'Сеанс завершён')]
    public function logout(Request $request): JsonResponse
    {
        $this->gateway->run($this->gateway->user(), 'logout', sessionToken: $request->cookies->get(Portal::Admin->cookie()));

        return $this->withSession($this->json(null, 204), $request, '', 1);
    }

    private function respond(Request $request, ActionResult $result): JsonResponse
    {
        $response = $this->json(['next' => $result->data['next'] ?? null, 'code' => $result->data['code'] ?? null]);
        if (!$result->account instanceof User) {
            return $response;
        }

        return $this->withSession(
            $response,
            $request,
            $this->authentication->openSession($result->account, Portal::Admin),
            time() + Authentication::SESSION_SECONDS,
        );
    }

    /** One session for the API and for EasyAdmin. The site does not get the cookie, because it has other addresses. */
    private function withSession(JsonResponse $response, Request $request, string $token, int $expires): JsonResponse
    {
        foreach ([Portal::Admin->path(), Portal::ADMIN_API] as $path) {
            $response->headers->setCookie(Cookie::create(Portal::Admin->cookie(), $token, $expires, $path, secure: $request->isSecure()));
        }

        return $response;
    }
}
