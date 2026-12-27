<?php

namespace App\Rest\Controller;

use App\Domain\Availability;
use App\Domain\DepartureStatus;
use App\Domain\HoldStatus;
use App\Domain\Report;
use App\Domain\TicketStatus;
use App\Entity\BoardingEvent;
use App\Entity\SeatHold;
use App\Entity\Ticket;
use App\Exception\ApiException;
use App\Rest\Gateway;
use App\Rest\Input\AbsenceInput;
use App\Rest\Input\BoardInput;
use App\Rest\Input\ExportInput;
use App\Rest\Input\HoldInput;
use App\Rest\Input\IssueInput;
use App\Rest\Input\PeriodQuery;
use App\Rest\Input\RebookInput;
use App\Rest\Input\TokenInput;
use App\Rest\Output\BoardingEventView;
use App\Rest\Output\ErrorView;
use App\Rest\Output\HoldView;
use App\Rest\Output\StaffDepartureView;
use App\Rest\Output\StaffOverviewView;
use App\Rest\Output\TicketView;
use App\Security\Voter\RightVoter;
use App\Service\AvailabilityCalculator;
use App\Service\SettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/staff')]
#[OA\Tag(name: 'Сотрудник', description: 'Оформление билетов, посадка и резервы.')]
#[OA\Response(response: 401, description: 'Нужен вход', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 403, description: 'Нет доступа', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
final class StaffController extends AbstractController
{
    public function __construct(
        private readonly Gateway $gateway,
        private readonly EntityManagerInterface $em,
        private readonly SettingsProvider $settings,
        private readonly AvailabilityCalculator $availability,
        #[Autowire('%env(int:NO_SHOW_MINUTES)%')]
        private readonly int $noShowMinutes,
    ) {
    }

    #[Route('/overview', methods: 'GET')]
    #[OA\Get(summary: 'Счётчики за период')]
    #[OA\Response(response: 200, description: 'Счётчики по рейсам, назначенным сотруднику', content: new Model(type: StaffOverviewView::class))]
    public function overview(#[MapQueryString(validationFailedStatusCode: 422)] PeriodQuery $query): JsonResponse
    {
        $rows = $this->visible($query);
        $active = array_filter($rows, static fn (Availability $a) => DepartureStatus::Cancelled !== $a->departure->status);
        $sum = static fn (string $field) => array_sum(array_column($active, $field));
        $tickets = $this->em->createQuery(
            'SELECT SUM(CASE WHEN t.status IN (:live) THEN 1 ELSE 0 END) AS live, SUM(CASE WHEN t.status IN (:live) THEN t.boarded ELSE 0 END) AS boarded,
             SUM(t.absent) AS absent FROM App\Entity\Ticket t WHERE t.departure IN (:ids)',
        )->setParameters(['live' => TicketStatus::LIVE, 'ids' => array_keys($rows)])->getSingleResult();
        $pending = $this->em->createQuery(
            'SELECT COUNT(h.id) FROM App\Entity\SeatHold h WHERE h.departure IN (:ids) AND h.employee = :employee AND h.status = :pending AND h.expiresAt > :now',
        )->setParameters([
            'ids' => array_keys($rows), 'employee' => $this->gateway->employee()->userId, 'pending' => HoldStatus::Pending->value, 'now' => new \DateTimeImmutable(),
        ])->getSingleScalarResult();

        return $this->json(new StaffOverviewView(
            $sum('capacity'), (int) $tickets['live'], $sum('used'), $sum('held'), (int) $tickets['boarded'], (int) $tickets['absent'],
            \count($rows) - \count($active), (int) $pending,
        ));
    }

    #[Route('/departures', methods: 'GET')]
    #[OA\Get(summary: 'Рейсы за период с загрузкой')]
    #[OA\Response(response: 200, description: 'Рейсы, назначенные сотруднику', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: StaffDepartureView::class))))]
    public function departures(#[MapQueryString(validationFailedStatusCode: 422)] PeriodQuery $query): JsonResponse
    {
        return $this->json(array_map(StaffDepartureView::from(...), array_values($this->visible($query))));
    }

    #[Route('/tickets', methods: 'GET')]
    #[OA\Get(summary: 'Билеты на рейсы за период')]
    #[OA\Response(response: 200, description: 'Билеты без содержимого QR-кода', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: TicketView::class))))]
    public function tickets(
        #[MapQueryString(validationFailedStatusCode: 422)] PeriodQuery $query,
        #[MapQueryParameter] #[OA\Parameter(name: 'email', in: 'query', description: 'Полный адрес пассажира. В ответе он по-прежнему скрыт частично')] ?string $email = null,
    ): JsonResponse {
        $criteria = ['departure' => array_keys($this->visible($query))] + (null === $email ? [] : ['email' => mb_strtolower($email)]);
        $employee = $this->gateway->employee();
        $settings = $this->settings->get();

        return $this->json(array_map(
            fn (Ticket $t) => TicketView::from($t, $settings, $employee, withToken: false, noShowMinutes: $this->noShowMinutes),
            $this->em->getRepository(Ticket::class)->findBy($criteria, ['id' => 'DESC']),
        ));
    }

    #[Route('/tickets', methods: 'POST')]
    #[OA\Post(summary: 'Оформить билет пассажиру')]
    #[OA\Response(response: 201, description: 'Билет', content: new Model(type: TicketView::class))]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function issue(#[MapRequestPayload] IssueInput $input): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->employee(), 'issue', [
            'key' => $this->gateway->departureKey($input->departureId),
            'n' => $input->passengers,
            'email' => $input->email ?? '',
            'source' => $input->source,
            'consent' => $input->consent,
            'hold' => $input->holdId ?? '',
        ]);

        return $this->json(TicketView::from($result->entity, $this->settings->get(), $this->gateway->employee(), noShowMinutes: $this->noShowMinutes), 201);
    }

    #[Route('/tickets/check', methods: 'POST')]
    #[OA\Post(summary: 'Проверить билет по QR-коду')]
    #[OA\Response(response: 200, description: 'Билет действителен', content: new Model(type: TicketView::class))]
    public function check(#[MapRequestPayload] TokenInput $input): JsonResponse
    {
        return $this->json(TicketView::from($this->gateway->run($this->gateway->employee(), 'check', ['token' => $input->token])->entity, $this->settings->get(), $this->gateway->employee(), noShowMinutes: $this->noShowMinutes));
    }

    #[Route('/tickets/board', methods: 'POST')]
    #[OA\Post(summary: 'Подтвердить посадку всей группы или её части')]
    #[OA\Response(response: 200, description: 'Билет после посадки', content: new Model(type: TicketView::class))]
    public function board(#[MapRequestPayload] BoardInput $input): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->employee(), 'board', [
            'token' => $input->token, 'n' => $input->passengers, 'used' => $input->seenBoarded,
        ]);

        return $this->json(TicketView::from($result->entity, $this->settings->get(), $this->gateway->employee(), noShowMinutes: $this->noShowMinutes));
    }

    #[Route('/tickets/{number}/move', methods: 'POST')]
    #[OA\Post(summary: 'Перенести билет на другой рейс', description: 'До отправления, если посадки ещё не было. Оба рейса должны быть назначены сотруднику')]
    #[OA\Response(response: 201, description: 'Новый билет, прежний заменён', content: new Model(type: TicketView::class))]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function move(string $number, #[MapRequestPayload] RebookInput $input): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->employee(), 'rebook', [
            'id' => $number,
            'key' => $this->gateway->departureKey($input->departureId),
        ]);

        return $this->json(TicketView::from($result->entity, $this->settings->get(), $this->gateway->employee(), noShowMinutes: $this->noShowMinutes), 201);
    }

    #[Route('/tickets/{number}/resend', methods: 'POST')]
    #[OA\Post(summary: 'Отправить билет пассажиру ещё раз')]
    #[OA\Response(response: 204, description: 'Письмо поставлено в очередь')]
    public function resend(string $number): JsonResponse
    {
        $this->gateway->run($this->gateway->employee(), 'resend', ['id' => $number, 'token' => '']);

        return $this->json(null, 204);
    }

    #[Route('/tickets/{number}/absence', methods: 'POST')]
    #[OA\Post(summary: 'Отметить неявку и освободить места', description: 'Доступно через заданное число минут после отправления')]
    #[OA\Response(response: 204, description: 'Места освобождены')]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function absence(string $number, #[MapRequestPayload] AbsenceInput $input): JsonResponse
    {
        $this->gateway->run($this->gateway->employee(), 'absence', ['id' => $number, 'used' => $input->seenBoarded]);

        return $this->json(null, 204);
    }

    #[Route('/boarding-events', methods: 'GET')]
    #[OA\Get(summary: 'Посадки и неявки за период')]
    #[OA\Response(response: 200, description: 'События', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: BoardingEventView::class))))]
    public function events(#[MapQueryString(validationFailedStatusCode: 422)] PeriodQuery $query): JsonResponse
    {
        $events = $this->em->createQuery('SELECT e, t FROM App\Entity\BoardingEvent e JOIN e.ticket t WHERE t.departure IN (:ids) ORDER BY e.id DESC')
            ->setParameter('ids', array_keys($this->visible($query)))->getResult();

        return $this->json(array_map(fn (BoardingEvent $e) => BoardingEventView::from($e, $this->gateway->employee()), $events));
    }

    #[Route('/exports', methods: 'POST')]
    #[OA\Post(summary: 'Записать скачивание отчёта в журнал', description: 'Нужно право reports. Файл собирает браузер.')]
    #[OA\Response(response: 204, description: 'Скачивание записано')]
    #[IsGranted(RightVoter::REPORTS)]
    public function export(#[MapRequestPayload] ExportInput $input): JsonResponse
    {
        $this->gateway->run($this->gateway->employee(), 'export', ['report' => Report::from($input->report)->label().' '.$input->format]);

        return $this->json(null, 204);
    }

    #[Route('/holds', methods: 'GET')]
    #[OA\Get(summary: 'Резервы на рейсы за период')]
    #[OA\Response(response: 200, description: 'Резервы сотрудника', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: HoldView::class))))]
    public function holds(#[MapQueryString(validationFailedStatusCode: 422)] PeriodQuery $query): JsonResponse
    {
        $criteria = ['departure' => array_keys($this->visible($query)), 'employee' => $this->gateway->employee()->userId];

        $employee = $this->gateway->employee();

        return $this->json(array_map(
            static fn (SeatHold $h) => HoldView::from($h, $employee),
            $this->em->getRepository(SeatHold::class)->findBy($criteria, ['id' => 'DESC']),
        ));
    }

    #[Route('/holds', methods: 'POST')]
    #[OA\Post(summary: 'Запросить резерв мест')]
    #[OA\Response(response: 201, description: 'Резерв. Сверх квоты создаётся со статусом pending', content: new Model(type: HoldView::class))]
    #[OA\Response(response: 204, description: 'Повтор с тем же ключом, ничего не изменено')]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function hold(#[MapRequestPayload] HoldInput $input): JsonResponse
    {
        $hold = $this->gateway->run($this->gateway->employee(), 'reserve', [
            'key' => $this->gateway->departureKey($input->departureId),
            'n' => $input->seats,
            'until' => $input->until->getTimestamp() * 1000,
            'reason' => $input->reason,
        ])->entity;

        return $hold ? $this->json(HoldView::from($hold, $this->gateway->employee()), 201) : $this->json(null, 204);
    }

    #[Route('/holds/{id}', methods: 'DELETE')]
    #[OA\Delete(summary: 'Освободить резерв или отозвать запрос')]
    #[OA\Response(response: 204, description: 'Резерв закрыт')]
    public function releaseHold(string $id): JsonResponse
    {
        $this->gateway->run($this->gateway->employee(), 'releaseHold', ['id' => $id]);

        return $this->json(null, 204);
    }

    /** @return array<int, Availability> */
    private function visible(PeriodQuery $query): array
    {
        $actor = $this->gateway->employee();
        $days = (strtotime($query->to) - strtotime($query->from)) / 86400;
        ApiException::unless($days >= 0 && $days <= 31, 'Период от 1 до 32 дней');

        return array_filter(
            $this->availability->forPeriod($query->from, $query->to),
            static fn (Availability $a) => $actor->covers($a->departure)
                && DepartureStatus::Draft !== $a->departure->status
                && (null === $query->directionId || $a->departure->direction->id === $query->directionId)
                && (null === $query->transportId || $a->departure->transport->id === $query->transportId),
        );
    }
}
