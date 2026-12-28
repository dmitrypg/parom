<?php

namespace App\Rest\Output;

use App\Domain\TicketStatus;
use App\Entity\Settings;
use App\Entity\Ticket;
use OpenApi\Attributes as OA;

final readonly class TicketView
{
    /** @param list<int> $seats */
    public function __construct(
        #[OA\Property(example: '5D171973-A727')]
        public string $number,
        #[OA\Property(description: 'Содержимое QR-кода')]
        public ?string $token,
        #[OA\Property(description: 'Почта, скрытая частично. null: билет без почты', example: 'a***@example.ru')]
        public ?string $email,
        public DepartureInfo $departure,
        #[OA\Property(description: 'Пассажиров в билете без неявившихся')]
        public int $passengers,
        public array $seats,
        #[OA\Property(description: 'Прошли посадку')]
        public int $boarded,
        #[OA\Property(description: 'Не явились')]
        public int $absent,
        public TicketStatus $status,
        #[OA\Property(description: 'Точка оформления', example: 'Сайт')]
        public string $source,
        #[OA\Property(description: 'Всегда null, поле сохранено для совместимости')]
        public ?string $issuer,
        #[OA\Property(description: 'Предложенный перенос')]
        public ?DepartureInfo $offer,
        #[OA\Property(description: 'Клиент ещё может отменить бронь')]
        public bool $canCancel,
        #[OA\Property(description: 'До этого времени билет можно перенести на другой рейс. null: перенос недоступен')]
        public ?\DateTimeImmutable $changeUntil,
        #[OA\Property(description: 'Всегда false, поле сохранено для совместимости')]
        public bool $canMarkAbsence,
        #[OA\Property(description: 'Рейс сегодня, посадку можно отметить')]
        public bool $boardingDay,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function from(Ticket $t, Settings $settings): self
    {
        return new self(
            $t->number, $t->token, null === $t->email ? null : Ticket::mask($t->email), DepartureInfo::from($t->departure),
            $t->passengers, $t->seats, $t->boarded, $t->absent, $t->status, $t->source, null,
            $t->offer ? DepartureInfo::from($t->offer) : null, $t->isCancellable($settings),
            $t->changeableUntil($settings), false,
            $t->departure->isBoardingDay(), $t->createdAt,
        );
    }
}
