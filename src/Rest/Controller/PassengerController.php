<?php

namespace App\Rest\Controller;

use App\Entity\Ticket;
use App\Rest\Gateway;
use App\Rest\Input\BookingInput;
use App\Rest\Input\RebookInput;
use App\Rest\Input\ResendInput;
use App\Rest\Output\ErrorView;
use App\Rest\Output\TicketView;
use App\Service\SettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
#[OA\Tag(name: 'Билеты пассажира', description: 'Бронирование и билеты текущего пассажира')]
#[OA\Response(response: 401, description: 'Нужен вход', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 403, description: 'Нет доступа', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
final class PassengerController extends AbstractController
{
    public function __construct(
        private readonly Gateway $gateway,
        private readonly EntityManagerInterface $em,
        private readonly SettingsProvider $settings,
    ) {
    }

    #[Route('/tickets', methods: 'POST')]
    #[OA\Post(summary: 'Забронировать места', description: 'Нужен вход по коду из письма. Почта берётся из токена')]
    #[OA\Response(response: 201, description: 'Билет', content: new Model(type: TicketView::class))]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function book(#[MapRequestPayload] BookingInput $input): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->user(), 'book', [
            'key' => $this->gateway->departureKey($input->departureId),
            'n' => $input->passengers,
            'source' => $input->point,
        ]);

        return $this->json(TicketView::from($result->entity, $this->settings->get()), 201);
    }

    #[Route('/tickets', methods: 'GET')]
    #[OA\Get(summary: 'Мои билеты')]
    #[OA\Response(response: 200, description: 'Последние 200 билетов', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: TicketView::class))))]
    public function list(): JsonResponse
    {
        $settings = $this->settings->get();
        $tickets = $this->em->getRepository(Ticket::class)->findBy(['client' => $this->gateway->user()->client], ['id' => 'DESC'], 200);

        return $this->json(array_map(static fn (Ticket $t) => TicketView::from($t, $settings), $tickets));
    }

    #[Route('/tickets/{number}', methods: 'GET')]
    #[OA\Get(summary: 'Мой билет')]
    #[OA\Response(response: 200, description: 'Билет', content: new Model(type: TicketView::class))]
    #[OA\Response(response: 404, description: 'Билет не найден', content: new Model(type: ErrorView::class))]
    public function show(string $number): JsonResponse
    {
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['number' => $number, 'client' => $this->gateway->user()->client])
            ?? throw $this->createNotFoundException('Билет не найден');

        return $this->json(TicketView::from($ticket, $this->settings->get()));
    }

    #[Route('/tickets/{number}', methods: 'DELETE')]
    #[OA\Delete(summary: 'Отменить бронь', description: 'До закрытия рейса, если посадки ещё не было')]
    #[OA\Response(response: 204, description: 'Бронь отменена, места освобождены')]
    public function cancel(string $number): JsonResponse
    {
        $this->gateway->run($this->gateway->user(), 'cancel', ['id' => $number]);

        return $this->json(null, 204);
    }

    #[Route('/tickets/{number}/move', methods: 'POST')]
    #[OA\Post(summary: 'Перенести билет на другой рейс', description: 'До закрытия рейса, если посадки ещё не было. Направление и число пассажиров прежние')]
    #[OA\Response(response: 201, description: 'Новый билет, прежний заменён', content: new Model(type: TicketView::class))]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function move(string $number, #[MapRequestPayload] RebookInput $input): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->user(), 'rebook', [
            'id' => $number,
            'key' => $this->gateway->departureKey($input->departureId),
        ]);

        return $this->json(TicketView::from($result->entity, $this->settings->get()), 201);
    }

    #[Route('/tickets/{number}/resend', methods: 'POST')]
    #[OA\Post(summary: 'Отправить билет на почту ещё раз')]
    #[OA\Response(response: 204, description: 'Письмо поставлено в очередь')]
    public function resend(string $number, #[MapRequestPayload] ?ResendInput $input = null): JsonResponse
    {
        $this->gateway->run($this->gateway->actor(), 'resend', ['id' => $number, 'token' => $input->token ?? '']);

        return $this->json(null, 204);
    }

    #[Route('/tickets/{number}/offer/accept', methods: 'POST')]
    #[OA\Post(summary: 'Принять предложенный перенос')]
    #[OA\Response(response: 201, description: 'Новый билет, прежний заменён', content: new Model(type: TicketView::class))]
    #[OA\Parameter(name: 'Idempotency-Key', in: 'header', description: 'UUID операции. Повтор с тем же ключом не выполняется второй раз', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    public function acceptOffer(string $number): JsonResponse
    {
        $actor = $this->gateway->user();
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['number' => $number, 'client' => $actor->client])
            ?? throw $this->createNotFoundException('Билет не найден');
        // A repeated request finds the ticket already replaced, so the offer is gone. The handler returns the new ticket by the key.
        $key = $ticket->offer?->key() ?? $ticket->departure->key();
        $result = $this->gateway->run($actor, 'move', ['id' => $number, 'key' => $key]);

        return $this->json(TicketView::from($result->entity, $this->settings->get()), 201);
    }

    #[Route('/tickets/{number}/offer', methods: 'DELETE')]
    #[OA\Delete(summary: 'Отказаться от переноса')]
    #[OA\Response(response: 204, description: 'Предложение отклонено')]
    public function declineOffer(string $number): JsonResponse
    {
        $this->gateway->run($this->gateway->user(), 'respond', ['id' => $number]);

        return $this->json(null, 204);
    }
}
