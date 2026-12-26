<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;

#[AdminDashboard(routePath: '/admin/easyadmin', routeName: 'easyadmin', routeOptions: ['methods' => ['GET']])]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Пролив')->setFaviconPath('/favicon.svg');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Главная', 'internal:home');
        yield MenuItem::subMenu('Справочники', 'internal:folder-open')->setSubItems([
            MenuItem::linkTo(TransportTypeCrudController::class, 'Виды транспорта'),
            MenuItem::linkTo(DirectionCrudController::class, 'Направления'),
            MenuItem::linkTo(BoardingPointCrudController::class, 'Точки посадки'),
        ])->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(UserCrudController::class, 'Сотрудники')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToUrl('Рабочее место сотрудника', null, '/staff');
        yield MenuItem::linkToUrl('Панель администратора', null, '/admin')->setPermission('ROLE_ADMIN');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()
            ->setName($user->getUserIdentifier())
            ->setMenuItems([MenuItem::linkToUrl('Учётная запись и выход', null, '/admin')]);
    }
}
