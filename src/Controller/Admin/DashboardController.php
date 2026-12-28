<?php

namespace App\Controller\Admin;

use App\Entity\Settings;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\ColorScheme;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\GrayScale;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;

#[AdminDashboard(routePath: '/admin/easyadmin', routeName: 'easyadmin', routeOptions: ['methods' => ['GET']])]
final class DashboardController extends AbstractDashboardController
{
    private const string LOGO = '<span class="proliv-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>Пролив</span>';

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle(self::LOGO)
            ->setFaviconPath('/favicon.svg')
            ->disableDarkMode()
            ->setDefaultColorScheme(ColorScheme::LIGHT)
            ->setTheme(
                Theme::new()
                    ->primaryColor('#ff6b00')
                    ->grays(GrayScale::SLATE)
                    ->radius('0.75rem'),
            );
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('/easyadmin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Главная', 'internal:home');
        yield MenuItem::linkTo(DepartureCrudController::class, 'Расписание', 'fa-regular fa-calendar');
        yield MenuItem::linkTo(VehicleCrudController::class, 'Транспортные средства', 'fa-solid fa-ship');
        yield MenuItem::linkTo(ScheduleTemplateCrudController::class, 'Шаблоны расписания', 'fa-regular fa-file');
        yield MenuItem::subMenu('Лимиты', 'fa-solid fa-sliders')->setSubItems([
            MenuItem::linkTo(LimitSettingsCrudController::class, 'Общие')->setAction(Action::EDIT)->setEntityId(Settings::ID),
            MenuItem::linkTo(LimitRuleCrudController::class, 'На период'),
        ])->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(ScheduleSlotCrudController::class, 'Слоты');
        yield MenuItem::subMenu('Справочники', 'internal:folder-open')->setSubItems([
            MenuItem::linkTo(TransportTypeCrudController::class, 'Виды транспорта'),
            MenuItem::linkTo(DirectionCrudController::class, 'Направления'),
            MenuItem::linkTo(BoardingPointCrudController::class, 'Точки посадки'),
        ])->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(UserCrudController::class, 'Сотрудники', 'fa-solid fa-users')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(TicketCrudController::class, 'Билеты и пассажиры', 'fa-solid fa-ticket')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(SeatHoldCrudController::class, 'Квоты и резерв', 'fa-solid fa-lock')->setPermission('ROLE_ADMIN');
        yield MenuItem::subMenu('Управление сайтом', 'fa-solid fa-globe')->setSubItems([
            MenuItem::linkTo(ContactCrudController::class, 'Контакты'),
            MenuItem::linkTo(TripStepCrudController::class, 'Шаги поездки'),
            MenuItem::linkTo(ContentBlockCrudController::class, 'Контентные блоки'),
            MenuItem::linkTo(AnnouncementCrudController::class, 'Объявления'),
            MenuItem::linkTo(FaqItemCrudController::class, 'Вопросы и ответы'),
            MenuItem::linkTo(SiteDocumentCrudController::class, 'Документы'),
        ])->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(SettingsCrudController::class, 'Настройки', 'fa-solid fa-gear')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(NotificationTemplateCrudController::class, 'Темы уведомлений', 'fa-regular fa-envelope')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(NotificationCrudController::class, 'Уведомления', 'fa-solid fa-inbox')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(AuditLogCrudController::class, 'Журнал действий', 'fa-solid fa-clock-rotate-left')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(ErrorLogCrudController::class, 'Ошибки', 'fa-solid fa-triangle-exclamation')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(QrController::class, 'QR-контроль', 'fa-solid fa-qrcode')->setPermission('ROLE_ADMIN');
//        yield MenuItem::linkToUrl('Панель администратора', null, '/admin')->setPermission('ROLE_ADMIN');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()
            ->setName($user->getUserIdentifier())
            ->setMenuItems([MenuItem::linkToUrl('Учётная запись и выход', null, '/admin')]);
    }
}
