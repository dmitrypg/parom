<?php

namespace App\Controller\Admin;

use App\Domain\Actor;
use App\Domain\DepartureKey;
use App\Domain\Moscow;
use App\Domain\TicketStatus;
use App\Entity\AuditLog;
use App\Entity\Ticket;
use App\Exception\ApiException;
use App\Security\ActorProvider;
use App\Security\EasyAdminScope;
use App\Service\AvailabilityCalculator;
use App\Service\Booking;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** @extends AbstractCrudController<Ticket> */
#[IsGranted('ROLE_STAFF')]
final class TicketCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly Booking $booking,
        private readonly Transaction $transaction,
        private readonly ActorProvider $actors,
        private readonly EasyAdminScope $scope,
        private readonly EntityManagerInterface $em,
        private readonly AvailabilityCalculator $availability,
        private readonly SettingsProvider $settings,
        private readonly CsrfTokenManagerInterface $csrf,
        #[Autowire('%env(int:NO_SHOW_MINUTES)%')]
        private readonly int $noShowMinutes,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Ticket::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Билет')
            ->setEntityLabelInPlural('Билеты и пассажиры')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['number', 'email'])
            ->setPaginatorPageSize(50);
    }

    public function configureActions(Actions $actions): Actions
    {
        $resend = Action::new('resend', 'Отправить ещё раз')
            ->linkToCrudAction('resend')
            ->displayIf(static fn (?Ticket $ticket) => $ticket instanceof Ticket && $ticket->status->isLive() && null !== $ticket->email)
            ->askConfirmation('Отправить билет на почту ещё раз?');
        $absence = Action::new('absence', 'Неявка')
            ->linkToCrudAction('absence')
            ->displayIf(fn (?Ticket $ticket) => $ticket instanceof Ticket && $ticket->canMissBoarding($this->noShowMinutes))
            ->askConfirmation('Освободить непогашенные места?');
        $admin = $this->scope->seesAll();
        $cancel = Action::new('cancel', 'Отменить')
            ->linkToCrudAction('cancel')
            ->displayIf(static fn (?Ticket $ticket) => $admin && $ticket instanceof Ticket && TicketStatus::Valid === $ticket->status)
            ->askConfirmation('Отменить бронь? Места освободятся.');
        $unboard = Action::new('unboard', 'Снять посадку')
            ->linkToCrudAction('unboard')
            ->displayIf(static fn (?Ticket $ticket) => $admin && $ticket instanceof Ticket && $ticket->boarded > 0 && $ticket->status->isLive())
            ->askConfirmation('Отменить посадку? Билет снова станет действующим.');
        $rebook = Action::new('rebook', 'Перенести')
            ->linkToCrudAction('rebook')
            ->displayIf(fn (?Ticket $ticket) => $ticket instanceof Ticket && null !== $ticket->changeableUntil($this->settings->get(), true));
        $offer = Action::new('offer', 'Предложить перенос')
            ->linkToCrudAction('offer')
            ->displayIf(static fn (?Ticket $ticket) => $admin && $ticket instanceof Ticket && TicketStatus::Valid === $ticket->status && 0 === $ticket->boarded && null !== $ticket->email);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $resend)
            ->add(Crud::PAGE_INDEX, $rebook)
            ->add(Crud::PAGE_INDEX, $absence)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_INDEX, $unboard)
            ->add(Crud::PAGE_INDEX, $offer)
            ->add(Crud::PAGE_DETAIL, $resend)
            ->add(Crud::PAGE_DETAIL, $rebook)
            ->add(Crud::PAGE_DETAIL, $absence)
            ->add(Crud::PAGE_DETAIL, $cancel)
            ->add(Crud::PAGE_DETAIL, $unboard)
            ->add(Crud::PAGE_DETAIL, $offer);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status', 'Статус')->setChoices(self::statusChoices()));
    }

    public function configureFields(string $pageName): iterable
    {
        $mask = !$this->scope->seesAll();
        yield TextField::new('number', 'Номер');
        yield TextField::new('email', 'Почта')
            ->formatValue(static fn (?string $email) => $mask ? Ticket::mask($email) : ($email ?? ''));
        yield AssociationField::new('departure', 'Рейс');
        yield IntegerField::new('passengers', 'Пассажиры');
        yield IntegerField::new('boarded', 'Посадка');
        yield IntegerField::new('absent', 'Неявка');
        yield ChoiceField::new('status', 'Статус')
            ->setChoices(self::statusChoices())
            ->formatValue(static fn (?TicketStatus $status) => $status?->label() ?? '');
        yield TextField::new('source', 'Источник')->hideOnIndex();
        yield ArrayField::new('seats', 'Места')->hideOnIndex();
        yield AssociationField::new('issuer', 'Оформил')->hideOnIndex();
        yield AssociationField::new('hold', 'Резерв')->hideOnIndex();
        yield AssociationField::new('offer', 'Предложенный рейс')->hideOnIndex();
        if (!$mask) {
            yield TextField::new('token', 'Код QR')->onlyOnDetail();
        }
        yield DateTimeField::new('createdAt', 'Создан')->setTimezone('Europe/Moscow')->hideOnIndex();
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        if (!$this->scope->seesAll()) {
            $query->join('entity.departure', 'staffDeparture');
            $this->scope->limitDepartures($query, 'staffDeparture');
        }

        return $query;
    }

    public function detail(AdminContext $context): KeyValueStore|Response
    {
        $ticket = $context->getEntity()->getInstance();
        if (!$ticket instanceof Ticket || !$this->scope->visibleTicket($ticket)) {
            throw new NotFoundHttpException('Билет не найден');
        }

        return parent::detail($context);
    }

    #[AdminRoute('/{id}/resend')]
    public function resend(AdminContext $context): Response
    {
        return $this->runShared($context, 'resend', function (Actor $actor, Ticket $ticket): void {
            $this->booking->resend($actor, $ticket, '');
        }, 'Письмо поставлено в очередь');
    }

    #[AdminRoute('/{id}/absence')]
    public function absence(AdminContext $context): Response
    {
        return $this->runShared($context, 'absence', function (Actor $actor, Ticket $ticket): void {
            $this->booking->markAbsent($actor, $ticket, $ticket->boarded);
        }, 'Неявка отмечена');
    }

    #[AdminRoute('/{id}/cancel')]
    public function cancel(AdminContext $context): Response
    {
        $this->denyStaffAdminAction();

        return $this->runShared($context, 'cancel', function (Actor $actor, Ticket $ticket): void {
            $this->booking->cancel($actor, $ticket);
        }, 'Билет отменён');
    }

    #[AdminRoute('/{id}/unboard')]
    public function unboard(AdminContext $context): Response
    {
        $this->denyStaffAdminAction();

        return $this->runShared($context, 'unboard', function (Actor $actor, Ticket $ticket): void {
            $this->booking->undoBoarding($actor, $ticket);
        }, 'Посадка снята');
    }

    #[AdminRoute('/{id}/rebook', options: ['methods' => ['GET', 'POST']])]
    public function rebook(AdminContext $context, Request $request): Response
    {
        return $this->chooseDeparture($context, $request, false);
    }

    #[AdminRoute('/{id}/offer', options: ['methods' => ['GET', 'POST']])]
    public function offer(AdminContext $context, Request $request): Response
    {
        $this->denyStaffAdminAction();

        return $this->chooseDeparture($context, $request, true);
    }

    private function chooseDeparture(AdminContext $context, Request $request, bool $offer): Response
    {
        $ticket = $this->ticket($context);
        if ($request->isMethod('POST')) {
            return $offer ? $this->saveOffer($ticket, $request) : $this->saveRebook($ticket, $request);
        }

        return $this->render('admin/ticket_departures.html.twig', [
            'ticket' => $ticket,
            'offer' => $offer,
            'rows' => $this->departureRows($ticket, $offer),
            'token' => $this->csrf->getToken('submit')->getValue(),
            'detailUrl' => $this->detailUrl($ticket->id),
        ]);
    }

    private function saveRebook(Ticket $ticket, Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('submit', (string) $request->request->get('_token')))) {
            return $this->notice('Проверьте данные', $ticket->id, false);
        }
        $id = $ticket->id;
        $number = $ticket->number;
        $key = (string) $request->request->get('key');
        try {
            $movedId = $this->transaction->shared(
                function () use ($number, $key): array {
                    $target = '' === $key ? null : DepartureKey::parse($key)->date;

                    return [$this->ticketDate($number), $target];
                },
                function () use ($id, $key, $number): int {
                    $ticket = $this->em->find(Ticket::class, $id) ?? throw new ApiException('Билет не найден');
                    $moved = $this->booking->rebook($this->actor(), $ticket, DepartureKey::parse($key), Uuid::v4()->toRfc4122());
                    $this->audit('rebook', $number, $key);

                    return $moved->id ?? throw new ApiException('Билет не найден');
                },
            );

            return $this->notice('Билет перенесён', $movedId, true);
        } catch (ApiException $e) {
            return $this->notice($e->getMessage(), $id, false);
        }
    }

    private function saveOffer(Ticket $ticket, Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('submit', (string) $request->request->get('_token')))) {
            return $this->notice('Проверьте данные', $ticket->id, false);
        }
        $id = $ticket->id;
        $number = $ticket->number;
        $key = (string) $request->request->get('key');
        try {
            $this->transaction->exclusive(function () use ($id, $key, $number): void {
                $ticket = $this->em->find(Ticket::class, $id) ?? throw new ApiException('Билет не найден');
                $this->booking->offer($this->actor(), $ticket, DepartureKey::parse($key));
                $this->audit('offer', $number, $key);
            });

            return $this->notice('Перенос предложен', $id, true);
        } catch (ApiException $e) {
            return $this->notice($e->getMessage(), $id, false);
        }
    }

    /** @param callable(Actor, Ticket): void $operation */
    private function runShared(AdminContext $context, string $action, callable $operation, string $success): Response
    {
        $ticket = $this->ticket($context);
        $id = $ticket->id;
        $number = $ticket->number;
        try {
            $this->transaction->shared(
                fn (): array => [$this->ticketDate($number)],
                function () use ($id, $number, $action, $operation): void {
                    $ticket = $this->em->find(Ticket::class, $id) ?? throw new ApiException('Билет не найден');
                    $operation($this->actor(), $ticket);
                    $this->audit($action, $number, '');
                },
            );

            return $this->notice($success, $id, true);
        } catch (ApiException $e) {
            return $this->notice($e->getMessage(), $id, false);
        }
    }

    private function notice(string $message, ?int $id, bool $ok): Response
    {
        return $this->render('admin/ticket_notice.html.twig', [
            'message' => $message,
            'ok' => $ok,
            'detailUrl' => $this->detailUrl($id),
        ]);
    }

    private function ticket(AdminContext $context): Ticket
    {
        $ticket = $context->getEntity()->getInstance();
        if (!$ticket instanceof Ticket || !$this->scope->visibleTicket($ticket)) {
            throw new ApiException('Билет не найден');
        }

        return $ticket;
    }

    private function actor(): Actor
    {
        return $this->actors->create($this->getUser());
    }

    private function denyStaffAdminAction(): void
    {
        if (!$this->scope->seesAll()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function ticketDate(string $number): ?string
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT d.service_date FROM ticket t JOIN departure d ON d.id = t.departure_id WHERE t.number = ?',
            [$number],
        ) ?: null;
    }

    private function audit(string $action, string $number, string $details): void
    {
        $user = $this->getUser();
        $this->em->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            $action,
            $number,
            mb_substr($details, 0, 500),
        ));
    }

    private function detailUrl(?int $id): string
    {
        return $this->container->get(AdminUrlGenerator::class)
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($id)
            ->generateUrl();
    }

    /** @return list<array{key: string, label: string}> */
    private function departureRows(Ticket $ticket, bool $offer): array
    {
        $from = Moscow::today();
        $to = Moscow::today($this->settings->get()->openDays);
        $rows = [];
        foreach ($this->availability->forPeriod($from, $to) as $availability) {
            $departure = $availability->departure;
            if ($departure->id === $ticket->departure->id) {
                continue;
            }
            if ($offer) {
                // /admin offers any open departure that can hold the group. Booking::offer does not keep the direction.
                if ($availability->closed || $availability->limit < $ticket->passengers) {
                    continue;
                }
            } elseif ($departure->direction->id !== $ticket->departure->direction->id
                || $availability->free < $ticket->passengers
                || $departure->departsAt <= new \DateTimeImmutable()
                || !$this->scope->covers($departure)) {
                continue;
            }
            $rows[] = [
                'key' => $departure->key(),
                'label' => sprintf('%s %s %s · %s · свободно %d', $departure->date, $departure->time, $departure->direction, $departure->transport->name, $availability->free),
            ];
        }

        return $rows;
    }

    /** @return array<string, string> */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (TicketStatus::cases() as $status) {
            $choices[$status->label()] = $status->value;
        }

        return $choices;
    }
}
