<?php

namespace App\Rest\Controller;

use App\Rest\Input\ClientErrorInput;
use App\Rest\Output\ErrorView;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

/** A request that is lost on the way leaves no trace on the server, so the browser reports it later. */
#[OA\Tag(name: 'Сайт и рейсы')]
final readonly class ClientErrorController
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    #[Route('/api/v1/client-errors', methods: 'POST')]
    #[RateLimit('client_error')]
    #[OA\Post(summary: 'Сообщить об обрыве связи', description: 'Браузер отправляет это сам, когда связь восстановилась. Запись попадает в журнал ошибок')]
    #[OA\Response(response: 204, description: 'Записано')]
    #[OA\Response(response: 422, description: 'Ошибки в полях запроса', content: new Model(type: ErrorView::class))]
    #[OA\Response(response: 429, description: 'Больше 30 сообщений в час с одного адреса', content: new Model(type: ErrorView::class))]
    #[Security(name: null)]
    public function __invoke(#[MapRequestPayload] ClientErrorInput $input, Request $request): Response
    {
        $this->logger->error('Браузер: {problem}, {method} {path}, {time} МСК. Сеть в браузере: {network}. Повтор: {retry}. {browser}', [
            'problem' => $input->status ? 'непонятный ответ с кодом '.$input->status : 'нет связи с сервером',
            'method' => $input->method,
            'path' => $input->path,
            'time' => new \DateTimeImmutable('-'.$input->secondsAgo.' seconds', new \DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i:s'),
            'network' => $input->online ? 'есть' : 'нет',
            'retry' => $input->recovered ? 'помог' : 'не помог или не делался',
            'browser' => mb_substr((string) $request->headers->get('User-Agent'), 0, 200),
        ]);

        return new Response(status: 204);
    }
}
