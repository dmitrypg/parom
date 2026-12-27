<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** Sends a guest to the login of the EasyAdmin panel that the address belongs to. */
final class EasyAdminEntryPoint implements AuthenticationEntryPointInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): RedirectResponse
    {
        $path = str_starts_with($request->getPathInfo(), '/staff/easyadmin')
            ? '/staff/easyadmin-login'
            : '/admin?easyadmin=1';

        return new RedirectResponse($path);
    }
}
