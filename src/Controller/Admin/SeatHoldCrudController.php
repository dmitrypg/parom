<?php

namespace App\Controller\Admin;

use App\Domain\Actor;
use App\Domain\DepartureKey;
use App\Domain\HoldStatus;
use App\Domain\Moscow;
use App\Domain\Right;
use App\Entity\AuditLog;
use App\Entity\Departure;
use App\Entity\SeatHold;
use App\Exception\ApiException;
use App\Security\ActorProvider;
use App\Security\EasyAdminScope;
use App\Service\AvailabilityCalculator;
use App\Service\Holds;
use App\Service\SettingsProvider;
use App\Service\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<SeatHold> */
#[IsGranted('ROLE_STAFF')]
final class SeatHoldCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly Holds $holds,
        private readonly Transaction $transaction,
        private readonly ActorProvider $actors,
        private readonly EasyAdminScope $scope,
        private readonly EntityManagerInterface $em,
        private readonly AvailabilityCalculator $availability,
        private readonly SettingsProvider $settings,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return SeatHold::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Резерв')
            ->setEntityLabelInPlural('Квоты и резерв')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['id', 'reason', 'employee.email'])
            ->setPaginatorPageSize(50);
    }

    public function configureActions(Actions $actions): Actions
    {
        $approve = Action::new('approve', 'Согласовать')
            ->linkToCrudAction('approve')
            ->displayIf(fn (?SeatHold $hold) => $this->pending($hold) && $this->scope->seesAll())
            ->askConfirmation('Согласовать запрос? Места закрепятся за сотрудником.');
        $reject = Action::new('reject', 'Отклонить')
            ->linkToCrudAction('reject')
            ->displayIf(fn (?SeatHold $hold) => $this->pending($hold) && $this->scope->seesAll())
            ->askConfirmation('Отклонить запрос?');
        $revoke = Action::new('revoke', 'Отозвать')
            ->linkToCrudAction('revoke')
            ->displayIf(fn (?SeatHold $hold) => $this->canRelease($hold) && HoldStatus::Pending === $hold->currentStatus())
            ->askConfirmation('Отозвать запрос?');
        $release = Action::new('release', 'Освободить')
            ->linkToCrudAction('release')
            ->displayIf(fn (?SeatHold $hold) => $this->canRelease($hold) && HoldStatus::Active === $hold->currentStatus())
            ->askConfirmation('Освободить резерв? Места вернутся в продажу.');
        $request = Action::new('request', 'Запросить')
            ->linkToCrudAction('request')
            ->createAsGlobalAction()
            ->displayIf(fn () => !$this->scope->seesAll());

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $request)
            ->add(Crud::PAGE_INDEX, $approve)
            ->add(Crud::PAGE_INDEX, $reject)
            ->add(Crud::PAGE_INDEX, $revoke)
            ->add(Crud::PAGE_INDEX, $release)
            ->add(Crud::PAGE_DETAIL, $approve)
            ->add(Crud::PAGE_DETAIL, $reject)
            ->add(Crud::PAGE_DETAIL, $revoke)
            ->add(Crud::PAGE_DETAIL, $release);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status', 'Статус')->setChoices(self::statusChoices()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Номер')->hideOnIndex();
        yield AssociationField::new('departure', 'Рейс');
        yield AssociationField::new('employee', 'Сотрудник');
        yield IntegerField::new('requested', 'Запрос');
        yield IntegerField::new('spent', 'Выдано');
        yield IntegerField::new('seats', 'Резерв');
        yield ChoiceField::new('status', 'Статус')
            ->setChoices(self::statusChoices())
            ->formatValue(static function (?HoldStatus $status, mixed $hold): string {
                $current = $hold instanceof SeatHold ? $hold->currentStatus() : $status;

                return $current?->label() ?? '';
            });
        yield DateTimeField::new('expiresAt', 'До')->setTimezone('Europe/Moscow');
        yield TextField::new('reason', 'Причина')->hideOnIndex();
        yield DateTimeField::new('wantedUntil', 'Запрошенный срок')->setTimezone('Europe/Moscow')->hideOnIndex();
        yield AssociationField::new('decidedBy', 'Решил')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Создан')->setTimezone('Europe/Moscow')->hideOnIndex();
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        if (!$this->scope->seesAll()) {
            $query->andWhere('entity.employee = :staffEmployee')->setParameter('staffEmployee', $this->scope->user());
            $query->join('entity.departure', 'staffDeparture');
            $this->scope->limitDepartures($query, 'staffDeparture');
        }

        return $query;
    }

    public function detail(AdminContext $context): KeyValueStore|Response
    {
        $hold = $context->getEntity()->getInstance();
        if (!$hold instanceof SeatHold || !$this->scope->visibleHold($hold)) {
            throw new NotFoundHttpException('Резерв не найден');
        }

        return parent::detail($context);
    }

    #[AdminRoute('/request', options: ['methods' => ['GET', 'POST']])]
    public function request(AdminContext $context, Request $request): Response
    {
        if ($this->scope->seesAll()) {
            throw $this->createAccessDeniedException();
        }
        $error = '';
        if ($request->isMethod('POST')) {
            try {
                return $this->saveRequest($request);
            } catch (ApiException $e) {
                $error = $e->getMessage();
            }
        }

        return $this->render('admin/hold_request.html.twig', [
            'rows' => $this->departureRows(),
            'token' => $this->csrf->getToken('submit')->getValue(),
            'indexUrl' => $this->indexUrl(),
            'error' => $error,
        ]);
    }

    #[AdminRoute('/{id}/approve')]
    public function approve(AdminContext $context): Response
    {
        return $this->decide($context, true, 'Запрос согласован');
    }

    #[AdminRoute('/{id}/reject')]
    public function reject(AdminContext $context): Response
    {
        return $this->decide($context, false, 'Запрос отклонён');
    }

    #[AdminRoute('/{id}/revoke')]
    public function revoke(AdminContext $context): Response
    {
        return $this->releaseHold($context, 'Запрос отозван');
    }

    #[AdminRoute('/{id}/release')]
    public function release(AdminContext $context): Response
    {
        return $this->releaseHold($context, 'Резерв освобождён');
    }

    private function saveRequest(Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('submit', (string) $request->request->get('_token')))) {
            throw new ApiException('Проверьте данные');
        }
        $departure = $this->em->find(Departure::class, (int) $request->request->get('departure'));
        if (!$departure instanceof Departure || !$this->scope->visibleDeparture($departure)) {
            throw new ApiException('Резерв недоступен');
        }
        $until = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $request->request->get('until'), Moscow::zone());
        ApiException::unless($until instanceof \DateTimeImmutable, 'Проверьте срок резерва');
        $seats = (int) $request->request->get('seats');
        $reason = mb_substr(trim((string) $request->request->get('reason')), 0, 500);
        $hold = $this->transaction->shared(
            fn (): array => [$departure->date],
            function () use ($departure, $seats, $until, $reason): SeatHold {
                $hold = $this->holds->request($this->actor(), DepartureKey::parse($departure->key()), $seats, $until->setTimezone(new \DateTimeZone('UTC')), $reason);
                $this->audit('reserve', $hold->id, (string) $seats);

                return $hold;
            },
        );

        return $this->notice(HoldStatus::Pending === $hold->currentStatus() ? 'Запрос отправлен на согласование' : 'Резерв создан', $hold->id, true);
    }

    private function decide(AdminContext $context, bool $approve, string $success): Response
    {
        if (!$this->scope->seesAll()) {
            throw $this->createAccessDeniedException();
        }
        $hold = $this->hold($context);
        $id = $hold->id;
        try {
            $this->transaction->exclusive(function () use ($id, $approve): void {
                $hold = $this->em->find(SeatHold::class, $id) ?? throw new ApiException('Резерв не найден');
                $this->holds->decide($this->actor(), $hold, $approve);
                $this->audit('approve', $id, $approve ? '1' : '0');
            });

            return $this->notice($success, $id, true);
        } catch (ApiException $e) {
            return $this->notice($e->getMessage(), $id, false);
        }
    }

    private function releaseHold(AdminContext $context, string $success): Response
    {
        $hold = $this->hold($context);
        $id = $hold->id;
        try {
            $this->transaction->shared(
                fn (): array => [$this->holdDate($id)],
                function () use ($id): void {
                    $hold = $this->em->find(SeatHold::class, $id) ?? throw new ApiException('Резерв не найден');
                    $this->holds->release($this->actor(), $hold);
                    $this->audit('releaseHold', $id, '');
                },
            );

            return $this->notice($success, $id, true);
        } catch (ApiException $e) {
            return $this->notice($e->getMessage(), $id, false);
        }
    }

    private function notice(string $message, string $id, bool $ok): Response
    {
        return $this->render('admin/hold_notice.html.twig', [
            'message' => $message,
            'ok' => $ok,
            'detailUrl' => $this->detailUrl($id),
        ]);
    }

    private function hold(AdminContext $context): SeatHold
    {
        $hold = $context->getEntity()->getInstance();
        if (!$hold instanceof SeatHold || !$this->scope->visibleHold($hold)) {
            throw new ApiException('Резерв не найден');
        }

        return $hold;
    }

    private function actor(): Actor
    {
        return $this->actors->create($this->getUser());
    }

    private function pending(?SeatHold $hold): bool
    {
        return $hold instanceof SeatHold && HoldStatus::Pending === $hold->currentStatus() && $this->actor()->can(Right::Operations);
    }

    private function canRelease(?SeatHold $hold): bool
    {
        if (!$hold instanceof SeatHold || !$hold->currentStatus()->isOpen()) {
            return false;
        }

        return $this->actor()->can(Right::Operations) || $hold->employee->id === $this->actor()->userId;
    }

    /** @return list<array{id: int, label: string}> */
    private function departureRows(): array
    {
        $from = Moscow::today();
        $to = Moscow::today($this->settings->get()->openDays);
        $rows = [];
        foreach ($this->availability->forPeriod($from, $to) as $availability) {
            $departure = $availability->departure;
            if (!$this->scope->visibleDeparture($departure) || $availability->closed || $availability->free < 1) {
                continue;
            }
            $rows[] = [
                'id' => $departure->id ?? 0,
                'label' => sprintf('%s · свободно %d', $departure, $availability->free),
            ];
        }

        return $rows;
    }

    private function holdDate(string $id): ?string
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT d.service_date FROM seat_hold h JOIN departure d ON d.id = h.departure_id WHERE h.id = ?',
            [$id],
        ) ?: null;
    }

    private function audit(string $action, string $id, string $details): void
    {
        $user = $this->getUser();
        $this->em->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            $action,
            $id,
            mb_substr($details, 0, 500),
        ));
    }

    private function indexUrl(): string
    {
        return $this->container->get(AdminUrlGenerator::class)
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->generateUrl();
    }

    private function detailUrl(string $id): string
    {
        return $this->container->get(AdminUrlGenerator::class)
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($id)
            ->generateUrl();
    }

    /** @return array<string, string> */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (HoldStatus::cases() as $status) {
            $choices[$status->label()] = $status->value;
        }

        return $choices;
    }
}
