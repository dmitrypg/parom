<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_STAFF')]
#[AdminRoute('/qr', name: 'qr', options: ['methods' => ['GET']])]
final class QrController extends AbstractController
{
    public function __invoke(): Response
    {
        return $this->render('admin/qr.html.twig');
    }
}
