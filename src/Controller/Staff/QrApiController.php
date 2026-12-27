<?php

namespace App\Controller\Staff;

use App\Api\Payload;
use App\Domain\Actor;
use App\Domain\Availability;
use App\Domain\DepartureKey;
use App\Domain\DepartureStatus;
use App\Entity\AuditLog;
use App\Entity\Direction;
use App\Entity\Ticket;
use App\Entity\TransportType;
use App\Exception\ApiException;
use App\Security\EasyAdminScope;
use App\Service\AvailabilityCalculator;
use App\Service\Booking;
use App\Service\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** Boarding check of the staff EasyAdmin panel. The page session cookie authenticates the request. */
#[IsGranted('ROLE_STAFF')]
final class QrApiController extends AbstractController
{
    public function __construct(
        private readonly EasyAdminScope $scope,
        private readonly Booking $booking,
        private readonly Transaction $transaction,
        private readonly AvailabilityCalculator $availability,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/staff/easyadmin/qr-api', name: 'staff_easyadmin_qr_api', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $this->assertSameOrigin($request);
            $data = Payload::fromJson($request->getContent());
            $actor = $this->scope->actor();

            return $this->json(match ($data->string('a', 20)) {
                'read' => $this->read($actor, $data),
                'check' => ['item' => $this->booking->check($actor, $data->required('token'))->toArray()],
                'board' => $this->board($actor, $data),
                'rebook' => $this->rebook($actor, $data),
                default => throw new ApiException('Неизвестная операция'),
            });
        } catch (ApiException $e) {
            return $this->json(['error' => $e->getMessage()], JsonResponse::HTTP_CONFLICT);
        }
    }

    /** @return array<string, mixed> */
    private function read(Actor $actor, Payload $data): array
    {
        $date = $data->date('d');
        $direction = $data->direction();
        $transport = $data->transport();
        $rows = array_filter(
            $this->availability->forPeriod($date, $date),
            static fn (Availability $a) => $actor->covers($a->departure)
                && DepartureStatus::Draft !== $a->departure->status
                && $a->departure->direction->index() === $direction
                && $a->departure->transport->index() === $transport,
        );
        $directions = $this->em->getRepository(Direction::class)->findBy([], ['id' => 'ASC']);
        $transports = $this->em->getRepository(TransportType::class)->findBy([], ['id' => 'ASC']);

        return [
            'directions' => array_map(static fn (Direction $d) => ['name' => $d->name, 'from' => $d->from, 'to' => $d->to], $directions),
            'transports' => array_map(static fn (TransportType $t) => ['name' => $t->name, 'icon' => $t->iconUrl()], $transports),
            'rows' => array_map(static fn (Availability $a) => $a->toArray(), array_values($rows)),
        ];
    }

    /** @return array<string, mixed> */
    private function board(Actor $actor, Payload $data): array
    {
        $ticket = $this->transaction->shared(
            fn (): array => [$this->ticketDate($data->required('token'))],
            function () use ($actor, $data) {
                $ticket = $this->booking->board($actor, $data->required('token'), $data->int('n', 1), $data->int('used'));
                $this->audit('board', $ticket->number, (string) $data->int('n', 1));

                return $ticket;
            },
        );

        return ['item' => $ticket->toArray()];
    }

    /** @return array<string, mixed> */
    private function rebook(Actor $actor, Payload $data): array
    {
        $ticket = $this->transaction->shared(
            fn (): array => [$this->ticketDateByNumber($data->string('id')), DepartureKey::parse($data->string('key'))->date],
            function () use ($actor, $data) {
                $current = $this->em->getRepository(Ticket::class)->findOneBy(['number' => $data->string('id')]);
                ApiException::unless($current && $actor->covers($current->departure), 'Билет не найден');
                $requestId = $data->has('req') && '' !== $data->string('req') ? $data->uuid('req') : Uuid::v4()->toRfc4122();
                $moved = $this->booking->rebook($actor, $current, DepartureKey::parse($data->string('key')), $requestId);
                $this->audit('rebook', $current->number, $data->string('key'));

                return $moved;
            },
        );

        return ['item' => $ticket->toArray()];
    }

    private function ticketDate(string $token): ?string
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT d.service_date FROM ticket t JOIN departure d ON d.id = t.departure_id WHERE t.token = ?',
            [$token],
        ) ?: null;
    }

    private function ticketDateByNumber(string $number): ?string
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT d.service_date FROM ticket t JOIN departure d ON d.id = t.departure_id WHERE t.number = ?',
            [$number],
        ) ?: null;
    }

    private function audit(string $action, string $object, string $details): void
    {
        $this->em->persist(new AuditLog(
            $this->getUser()?->getUserIdentifier() ?: 'Гость',
            $action,
            $object,
            mb_substr($details, 0, 500),
        ));
    }

    private function assertSameOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin');
        ApiException::unless(
            'json' === $request->getContentTypeFormat()
            && 'cross-site' !== $request->headers->get('Sec-Fetch-Site')
            && (null === $origin || $origin === $request->getSchemeAndHttpHost()),
            'Недопустимый запрос',
        );
    }
}
