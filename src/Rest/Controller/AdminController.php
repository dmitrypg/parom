<?php

namespace App\Rest\Controller;

use App\Api\Payload;
use App\Api\ViewBuilder;
use App\Exception\ApiException;
use App\Rest\Gateway;
use App\Rest\Output\ErrorView;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Operations of the administrator panel. The services check the fields and the separate rights of the administrator. */
#[Route('/api/v1/admin')]
#[OA\Tag(name: 'Администратор', description: 'Панель /admin. Нужен вход администратора. Направление r и транспорт v считаются с 0, key рейса: дата|r|v|время')]
#[OA\Response(response: 204, description: 'Выполнено')]
#[OA\Response(response: 401, description: 'Нужен вход', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 403, description: 'Нет доступа', content: new Model(type: ErrorView::class))]
#[OA\Response(response: 409, description: 'Операция отклонена, причина в поле error', content: new Model(type: ErrorView::class))]
final class AdminController extends AbstractController
{
    private const int MAX_BODY = 400_000;

    public function __construct(private readonly Gateway $gateway)
    {
    }

    #[Route('/panel', methods: 'GET')]
    #[OA\Get(summary: 'Данные панели: рейсы, билеты, резервы, справочники и настройки')]
    #[OA\Parameter(name: 'd', in: 'query', required: true, description: 'Первый день', schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end', in: 'query', description: 'Последний день, до 32 дней вместе с первым', schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'r', in: 'query', description: 'Направление, с 0', schema: new OA\Schema(type: 'integer', default: 0))]
    #[OA\Parameter(name: 'v', in: 'query', description: 'Вид транспорта, с 0', schema: new OA\Schema(type: 'integer', default: 0))]
    #[OA\Parameter(name: 'allR', in: 'query', description: '1: все направления', schema: new OA\Schema(type: 'integer', enum: [0, 1]))]
    #[OA\Parameter(name: 'allV', in: 'query', description: '1: все виды транспорта', schema: new OA\Schema(type: 'integer', enum: [0, 1]))]
    #[OA\Parameter(name: 'desk', in: 'query', description: '1: все разделы панели, иначе только рейсы дня', schema: new OA\Schema(type: 'integer', enum: [0, 1]))]
    #[OA\Response(response: 200, description: 'Состояние панели', content: new OA\JsonContent(type: 'object'))]
    public function panel(Request $request, ViewBuilder $view): JsonResponse
    {
        $query = $request->query;

        return $this->json($view->build($this->gateway->user(), new Payload([
            'd' => $query->getString('d'),
            'end' => $query->getString('end') ?: null,
            'r' => $query->getInt('r'),
            'v' => $query->getInt('v'),
            'allR' => $query->getBoolean('allR'),
            'allV' => $query->getBoolean('allV'),
            'desk' => $query->getBoolean('desk'),
        ])));
    }

    #[Route('/tickets', methods: 'POST')]
    #[OA\Post(summary: 'Оформить билет')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['key' => '2026-12-29|0|0|09:00', 'n' => 2, 'email' => 'name@example.test', 'consent' => true, 'source' => 'Керчь', 'hold' => '']))]
    #[OA\Response(response: 200, description: 'Билет', content: new OA\JsonContent(type: 'object'))]
    public function issue(Request $request): JsonResponse
    {
        return $this->run('issue', $this->body($request));
    }

    #[Route('/tickets/{number}', methods: 'DELETE')]
    #[OA\Delete(summary: 'Отменить билет')]
    public function cancelTicket(string $number): JsonResponse
    {
        return $this->run('cancel', ['id' => $number]);
    }

    #[Route('/tickets/{number}/move', methods: 'POST')]
    #[OA\Post(summary: 'Перенести билет на другой рейс')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['key' => '2026-12-29|0|0|09:00']))]
    #[OA\Response(response: 200, description: 'Новый билет', content: new OA\JsonContent(type: 'object'))]
    public function moveTicket(string $number, Request $request): JsonResponse
    {
        return $this->run('rebook', ['id' => $number] + $this->body($request));
    }

    #[Route('/tickets/{number}/offer', methods: 'POST')]
    #[OA\Post(summary: 'Предложить пассажиру другой рейс')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['key' => '2026-12-29|0|0|09:00']))]
    public function offer(string $number, Request $request): JsonResponse
    {
        return $this->run('offer', ['id' => $number] + $this->body($request));
    }

    #[Route('/tickets/{number}/resend', methods: 'POST')]
    #[OA\Post(summary: 'Отправить билет на почту ещё раз')]
    public function resend(string $number): JsonResponse
    {
        return $this->run('resend', ['id' => $number]);
    }

    #[Route('/tickets/{number}/absence', methods: 'POST')]
    #[OA\Post(summary: 'Отметить неявку')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['used' => 0]))]
    public function absence(string $number, Request $request): JsonResponse
    {
        return $this->run('absence', ['id' => $number] + $this->body($request));
    }

    #[Route('/tickets/{number}/boarding', methods: 'DELETE')]
    #[OA\Delete(summary: 'Отменить ошибочную посадку')]
    #[OA\Response(response: 200, description: 'Билет', content: new OA\JsonContent(type: 'object'))]
    public function unboard(string $number): JsonResponse
    {
        return $this->run('unboard', ['id' => $number]);
    }

    #[Route('/boarding/check', methods: 'POST')]
    #[OA\Post(summary: 'Проверить билет по коду из QR')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['token' => '3f6c0f3e-0000-4000-8000-000000000000']))]
    #[OA\Response(response: 200, description: 'Билет', content: new OA\JsonContent(type: 'object'))]
    public function checkTicket(Request $request): JsonResponse
    {
        return $this->run('check', $this->body($request));
    }

    #[Route('/boarding', methods: 'POST')]
    #[OA\Post(summary: 'Отметить посадку', description: 'used: сколько человек уже прошло по данным экрана')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['token' => '3f6c0f3e-0000-4000-8000-000000000000', 'n' => 2, 'used' => 0]))]
    #[OA\Response(response: 200, description: 'Билет', content: new OA\JsonContent(type: 'object'))]
    public function board(Request $request): JsonResponse
    {
        return $this->run('board', $this->body($request));
    }

    #[Route('/holds', methods: 'POST')]
    #[OA\Post(summary: 'Запросить резерв мест', description: 'until: время окончания в миллисекундах')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['key' => '2026-12-29|0|0|09:00', 'n' => 4, 'until' => 1798527600000, 'reason' => 'Группа']))]
    public function hold(Request $request): JsonResponse
    {
        return $this->run('reserve', $this->body($request));
    }

    #[Route('/holds/{id}/decision', methods: 'POST')]
    #[OA\Post(summary: 'Согласовать или отклонить резерв')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['yes' => true]))]
    public function decideHold(string $id, Request $request): JsonResponse
    {
        return $this->run('approve', ['id' => $id] + $this->body($request));
    }

    #[Route('/holds/{id}', methods: 'DELETE')]
    #[OA\Delete(summary: 'Освободить резерв')]
    public function releaseHold(string $id): JsonResponse
    {
        return $this->run('releaseHold', ['id' => $id]);
    }

    #[Route('/departures', methods: 'POST')]
    #[OA\Post(summary: 'Создать рейсы', description: 'publish: true публикует рейсы, false сохраняет черновики')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['publish' => true, 'items' => [['key' => '2026-12-29|0|0|09:00', 'bus' => 'P1', 'cap' => 60, 'limit' => 60, 'quota' => 4, 'close' => 15, 'release' => 30]]]))]
    public function createDepartures(Request $request): JsonResponse
    {
        return $this->run('create', $this->body($request));
    }

    #[Route('/departures/preview', methods: 'POST')]
    #[OA\Post(summary: 'Проверить рейсы без сохранения')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['items' => [['key' => '2026-12-29|0|0|09:00', 'bus' => 'P1', 'cap' => 60, 'limit' => 60, 'quota' => 4, 'close' => 15, 'release' => 30]]]))]
    public function previewDepartures(Request $request): JsonResponse
    {
        return $this->run('preview', $this->body($request));
    }

    #[Route('/departures', methods: 'PATCH')]
    #[OA\Patch(summary: 'Изменить выбранные рейсы', description: 'Статус «Отменён» отменяет билеты и отправляет письма')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['keys' => ['2026-12-29|0|0|09:00'], 'patch' => ['status' => 'Опубликован', 'limit' => 50, 'quota' => 4, 'close' => 15, 'release' => 30]]))]
    public function changeDepartures(Request $request): JsonResponse
    {
        return $this->run('batch', $this->body($request));
    }

    #[Route('/departures/move', methods: 'POST')]
    #[OA\Post(summary: 'Перенести рейс вместе с билетами')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['key' => '2026-12-29|0|0|09:00', 'target' => '2026-12-29|0|0|11:00']))]
    public function moveDeparture(Request $request): JsonResponse
    {
        return $this->run('delay', $this->body($request));
    }

    #[Route('/vehicles', methods: 'PUT')]
    #[OA\Put(summary: 'Добавить или изменить транспортное средство', description: 'Без id создаётся новое')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['vehicle' => ['id' => 'P1', 'name' => 'Паром', 'v' => 0, 'dirs' => [0, 1], 'cap' => 60, 'limit' => 500, 'duration' => 40, 'prep' => 15, 'paused' => false]]))]
    public function saveVehicle(Request $request): JsonResponse
    {
        return $this->run('vehicle', $this->body($request));
    }

    #[Route('/schedule-templates', methods: 'POST')]
    #[OA\Post(summary: 'Сохранить шаблон расписания')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['name' => 'Лето', 'values' => ['bus' => 'P1', 'days' => ['1', '2'], 'times' => '09:00 12:00', 'cap' => '60', 'limit' => '60', 'quota' => '4', 'close' => '15', 'release' => '30']]))]
    public function saveTemplate(Request $request): JsonResponse
    {
        return $this->run('template', $this->body($request));
    }

    #[Route('/limits', methods: 'PUT')]
    #[OA\Put(summary: 'Сохранить общие лимиты', description: 'dir: лимиты направлений, limits: лимиты видов транспорта')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['day' => 500, 'dir' => [300, 300], 'limits' => [500, 500, 500], 'max' => 8, 'user' => 8, 'trip' => 2, 'open' => 90, 'close' => 15, 'quota' => 4, 'release' => 30]))]
    public function saveLimits(Request $request): JsonResponse
    {
        return $this->run('limits', $this->body($request));
    }

    #[Route('/limit-rules', methods: 'POST')]
    #[OA\Post(summary: 'Добавить лимит на период')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['d' => '2026-12-29', 'end' => '2026-12-31', 'r' => 0, 'v' => 0, 'allR' => false, 'allV' => true, 'limit' => 100]))]
    public function addRule(Request $request): JsonResponse
    {
        return $this->run('rule', ['id' => ''] + $this->body($request));
    }

    #[Route('/limit-rules/{id}', methods: 'DELETE')]
    #[OA\Delete(summary: 'Снять лимит на период')]
    public function deleteRule(string $id): JsonResponse
    {
        return $this->run('rule', ['id' => $id]);
    }

    #[Route('/users', methods: 'PUT')]
    #[OA\Put(summary: 'Добавить или изменить учётную запись', description: 'r, v, point: номер с 0 или -1, если ограничения нет. Все сеансы человека завершаются')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['member' => ['email' => 'name@example.test', 'password' => '', 'role' => 'Сотрудник', 'blocked' => false, 'rights' => ['reports'], 'r' => -1, 'v' => -1, 'point' => -1, 'key' => '']]))]
    public function saveUser(Request $request): JsonResponse
    {
        return $this->run('staff', $this->body($request));
    }

    #[Route('/mail-subjects', methods: 'PUT')]
    #[OA\Put(summary: 'Сохранить темы писем', description: 'messages: тема для каждого вида письма')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['messages' => ['Билет' => 'Ваш билет']]))]
    public function saveSubjects(Request $request): JsonResponse
    {
        return $this->run('messages', $this->body($request));
    }

    #[Route('/boarding-points', methods: 'PUT')]
    #[OA\Put(summary: 'Сохранить точку посадки', description: 'point: 9 строк: название, адрес, проезд, парковка, режим работы, расстояние, въезд, фото посадки, фото парковки')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['r' => 0, 'v' => 0, 'point' => ['Морской вокзал', 'ул. Морская, 1', '', '', '', '', '', '', '']]))]
    public function savePoint(Request $request): JsonResponse
    {
        return $this->run('content', $this->body($request));
    }

    #[Route('/content/{section}', requirements: ['section' => 'meta|mail|contacts|steps|blocks|announcements|faq'], methods: 'PUT')]
    #[OA\Put(summary: 'Сохранить раздел текстов сайта', description: 'meta: title, description. mail: intro, signature. Остальные разделы: список rows, он заменяет прежний')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['rows' => [['question' => 'Можно ли взять багаж?', 'answer' => 'Да', 'enabled' => true]]]))]
    public function saveContent(string $section, Request $request): JsonResponse
    {
        return $this->run('site', ['section' => $section] + $this->body($request));
    }

    #[Route('/documents/{index}', requirements: ['index' => '\d+'], methods: 'PUT')]
    #[OA\Put(summary: 'Заменить документ', description: 'url: PDF до 240 КБ в виде data:application/pdf;base64')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['name' => 'Условия использования', 'url' => 'data:application/pdf;base64,...']))]
    public function saveDocument(int $index, Request $request): JsonResponse
    {
        return $this->run('doc', ['index' => $index] + $this->body($request));
    }

    #[Route('/ticket-settings', methods: 'PUT')]
    #[OA\Put(summary: 'Сохранить заголовок билета и источники')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['title' => 'Пролив', 'sources' => ['Сайт', 'Керчь']]))]
    public function saveTicketSettings(Request $request): JsonResponse
    {
        return $this->run('settings', $this->body($request));
    }

    #[Route('/exports', methods: 'POST')]
    #[OA\Post(summary: 'Записать выгрузку отчёта в журнал')]
    #[OA\RequestBody(content: new OA\JsonContent(example: ['report' => 'Бронирования xlsx']))]
    public function export(Request $request): JsonResponse
    {
        return $this->run('export', $this->body($request));
    }

    /** @param array<array-key, mixed> $data */
    private function run(string $action, array $data): JsonResponse
    {
        $result = $this->gateway->run($this->gateway->user(), $action, $data);

        return [] === $result->data ? $this->json(null, 204) : $this->json($result->data);
    }

    /** @return array<array-key, mixed> */
    private function body(Request $request): array
    {
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException();
        }
        ApiException::unless(\strlen($request->getContent()) <= self::MAX_BODY, 'Запрос слишком большой');

        return Payload::fromJson($request->getContent())->all();
    }
}
