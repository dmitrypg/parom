<?php

namespace App\Rest\Controller;

use App\Domain\Availability;
use App\Entity\BoardingPoint;
use App\Entity\Direction;
use App\Entity\SiteDocument;
use App\Entity\TransportType;
use App\Entity\TripStep;
use App\Rest\Gateway;
use App\Rest\Input\DepartureQuery;
use App\Rest\Input\TransportQuery;
use App\Rest\Output\BoardingPointView;
use App\Rest\Output\ContentView;
use App\Rest\Output\DepartureView;
use App\Rest\Output\DirectionView;
use App\Rest\Output\DocumentView;
use App\Rest\Output\ErrorView;
use App\Rest\Output\Reference;
use App\Rest\Output\SiteView;
use App\Rest\Output\TransportView;
use App\Service\AvailabilityCalculator;
use App\Service\Notifier;
use App\Service\SettingsProvider;
use App\Service\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

#[Route('/api/v1')]
#[OA\Tag(name: 'Сайт и рейсы', description: 'Справочники и свободные места, вход не нужен')]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
final class SiteApiController extends AbstractController
{
    public function __construct(
        private readonly Gateway $gateway,
        private readonly EntityManagerInterface $em,
        private readonly SettingsProvider $settings,
        private readonly AvailabilityCalculator $availability,
        private readonly SiteContent $content,
        private readonly Notifier $notifier,
    ) {
    }

    #[Route('/site', methods: 'GET')]
    #[OA\Get(summary: 'Настройки сайта, справочники, точки посадки и документы')]
    #[OA\Response(response: 200, description: 'Справочники', content: new Model(type: SiteView::class))]
    #[Security(name: null)]
    public function site(#[Autowire('%env(bool:APP_DEMO)%')] bool $demo): JsonResponse
    {
        $settings = $this->settings->get();
        $phone = $this->content->firstPhone();
        $all = fn (string $class, array $order) => $this->em->getRepository($class)->findBy([], $order);

        return $this->json(new SiteView(
            $demo, $this->notifier->isDeliveryEnabled(), $settings->ticketTitle, $phone->value ?? '', $phone->hours ?? '', $settings->maxGroup,
            array_map(static fn (TripStep $s) => $s->text, $this->content->steps()), $settings->sources,
            array_map(Reference::from(...), $all(Direction::class, ['prior' => 'DESC', 'id' => 'ASC'])),
            array_map(Reference::from(...), $all(TransportType::class, ['id' => 'ASC'])),
            array_map(BoardingPointView::from(...), $all(BoardingPoint::class, ['id' => 'ASC'])),
            array_map(DocumentView::from(...), $all(SiteDocument::class, ['position' => 'ASC'])),
        ));
    }

    #[Route('/content', methods: 'GET')]
    #[OA\Get(summary: 'Тексты сайта: контакты, шаги, блоки, объявления, вопросы')]
    #[OA\Response(response: 200, description: 'Только то, что нужно показать, в порядке показа', content: new Model(type: ContentView::class))]
    #[Security(name: null)]
    public function content(): JsonResponse
    {
        return $this->json(ContentView::from($this->settings->get(), $this->content), context: [AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true]);
    }

    #[Route('/directions', methods: 'GET')]
    #[OA\Get(summary: 'Направления с транспортом, точками посадки и местом прибытия')]
    #[OA\Response(response: 200, description: 'Направления в порядке показа', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: DirectionView::class))))]
    #[Security(name: null)]
    public function directions(): JsonResponse
    {
        $points = $this->em->createQuery('SELECT p, d, t FROM App\Entity\BoardingPoint p JOIN p.direction d JOIN p.transport t ORDER BY t.id')->getResult();

        return $this->json(array_map(
            static fn (Direction $d) => DirectionView::from($d, $points),
            $this->em->getRepository(Direction::class)->findBy([], ['prior' => 'DESC', 'id' => 'ASC']),
        ));
    }

    #[Route('/transports', methods: 'GET')]
    #[OA\Get(summary: 'Виды транспорта')]
    #[OA\Response(response: 200, description: 'Виды в порядке показа: id, название, slug, адрес иконки и видимость', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: TransportView::class))))]
    #[Security(name: null)]
    public function transports(#[MapQueryString(validationFailedStatusCode: 422, mapWhenEmpty: true)] TransportQuery $query): JsonResponse
    {
        $visible = $query->visible();
        $criteria = null === $visible ? [] : ['visible' => $visible];

        return $this->json(array_map(TransportView::from(...), $this->em->getRepository(TransportType::class)->findBy($criteria, ['id' => 'ASC'])));
    }

    #[Route('/departures', methods: 'GET')]
    #[OA\Get(summary: 'Рейсы на день и свободные места')]
    #[OA\Response(response: 200, description: 'Рейсы по времени отправления', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: DepartureView::class))))]
    #[Security(name: null)]
    public function departures(#[MapQueryString(validationFailedStatusCode: 422)] DepartureQuery $query): JsonResponse
    {
        $rows = array_filter(
            $this->availability->forPeriod($query->date, $query->date),
            static fn (Availability $a) => $a->departure->status->isPublic()
                && (null === $query->directionId || $a->departure->direction->id === $query->directionId)
                && (null === $query->transportId || $a->departure->transport->id === $query->transportId),
        );

        return $this->json(array_map(DepartureView::from(...), array_values($rows)));
    }
}
