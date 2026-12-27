<?php

namespace App\Controller\Staff;

use App\Controller\Admin\DepartureCrudController;
use App\Controller\Admin\QrController;
use App\Controller\Admin\SeatHoldCrudController;
use App\Controller\Admin\TicketCrudController;
use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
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
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_STAFF')]
#[AdminDashboard(
    routePath: '/staff/easyadmin',
    routeName: 'staff_easyadmin',
    routeOptions: ['methods' => ['GET']],
    allowedControllers: [
        self::class,
        DepartureCrudController::class,
        TicketCrudController::class,
        SeatHoldCrudController::class,
        QrController::class,
    ],
)]
final class DashboardController extends AbstractDashboardController
{
    private const string LOGO = '<span class="proliv-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>Пролив</span>';

    public function index(): Response
    {
        $user = $this->getUser();

        return $this->render('staff/dashboard.html.twig', [
            'assignment' => $user instanceof User ? $this->assignment($user) : [],
        ]);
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
        yield MenuItem::linkTo(TicketCrudController::class, 'Билеты и пассажиры', 'fa-solid fa-ticket');
        yield MenuItem::linkTo(SeatHoldCrudController::class, 'Квоты и резерв', 'fa-solid fa-lock');
        yield MenuItem::linkTo(QrController::class, 'QR-контроль', 'fa-solid fa-qrcode');
        yield MenuItem::linkToUrl('Рабочее место сотрудника', null, '/staff');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()
            ->setName($user->getUserIdentifier())
            ->setMenuItems([MenuItem::linkToUrl('Выход', null, '/staff/easyadmin-logout')]);
    }

    /** @return list<string> */
    private function assignment(User $user): array
    {
        $parts = [];
        if ($user->direction) {
            $parts[] = (string) $user->direction;
        }
        if ($user->transport) {
            $parts[] = $user->transport->name;
        }
        if ($user->point) {
            $parts[] = (string) $user->point;
        }
        if ($user->departure) {
            $parts[] = $user->departure->date.' '.$user->departure->time;
        }

        return $parts;
    }
}
