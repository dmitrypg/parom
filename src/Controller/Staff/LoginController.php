<?php

namespace App\Controller\Staff;

use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use App\Domain\Role;
use App\Exception\ApiException;
use App\Service\Authentication;
use App\Service\Captcha;
use App\Entity\User;
use App\Service\RoleResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** Login of the staff EasyAdmin panel. */
final class LoginController extends AbstractController
{
    public function __construct(
        private readonly Authentication $authentication,
        private readonly Captcha $captcha,
        private readonly RoleResolver $roles,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/staff/easyadmin-login', name: 'staff_easyadmin_login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirect('/staff/easyadmin');
        }
        $error = '';
        if ($request->isMethod('POST')) {
            try {
                return $this->open($request);
            } catch (ApiException $e) {
                $error = $e->getMessage();
            }
        }

        return $this->render('staff/login.html.twig', [
            'challenge' => $this->captcha->create(Portal::Staff, CaptchaPurpose::Password),
            'token' => $this->csrf->getToken('submit')->getValue(),
            'error' => $error,
            'email' => (string) $request->request->get('email'),
        ]);
    }

    #[Route('/staff/easyadmin-logout', name: 'staff_easyadmin_logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        $this->authentication->logout($request->cookies->get(Portal::Staff->cookie()));
        $response = $this->redirectToRoute('staff_easyadmin_login');
        $response->headers->setCookie(Cookie::create(
            Portal::Staff->cookie(),
            '',
            1,
            Portal::Staff->path(),
            secure: $request->isSecure(),
        ));

        return $response;
    }

    private function open(Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('submit', (string) $request->request->get('_token')))) {
            throw new ApiException('Проверьте данные');
        }
        $this->captcha->verify(
            (string) $request->request->get('captcha_id'),
            // SmartCaptcha adds its own field to the form.
            (string) $request->request->get(null === $this->captcha->clientKey() ? 'captcha' : 'smart-token'),
            Portal::Staff,
            CaptchaPurpose::Password,
        );
        $login = $this->authentication->loginByPassword(
            Portal::Staff,
            (string) $request->request->get('email'),
            (string) $request->request->get('password'),
        );
        $user = $login->account;
        if (!$user instanceof User || Role::Staff !== $this->roles->roleOf($user, Portal::Staff)) {
            throw new ApiException('Эта панель открыта сотруднику. Администратор входит через /admin.');
        }
        $response = $this->redirect('/staff/easyadmin');
        $response->headers->setCookie(Cookie::create(
            Portal::Staff->cookie(),
            $this->authentication->openSession($user, Portal::Staff),
            time() + Authentication::SESSION_SECONDS,
            Portal::Staff->path(),
            secure: $request->isSecure(),
        ));

        return $response;
    }
}
