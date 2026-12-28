<?php

namespace App\Rest;

use App\Exception\ApiException;
use App\Rest\Output\ErrorView;
use Doctrine\DBAL\Exception\DriverException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Turns exceptions of the REST API into App\Rest\Output\ErrorView. */
#[AsEventListener]
final readonly class ErrorListener
{
    public function __construct(
        #[Autowire('%kernel.debug%')]
        private bool $debug,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/v1/')) {
            return;
        }
        $e = $event->getThrowable();
        $headers = [];
        if ($e instanceof ApiException) {
            $status = ApiException::DENIED === $e->getMessage() ? 403 : 409;
            $error = new ErrorView($e->getMessage());
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            $error = $this->describe($e);
        } elseif ($e instanceof DriverException && str_starts_with((string) $e->getSQLState(), '22')) {
            // PostgreSQL rejects a value that does not fit the column, for example a too big id.
            $status = 422;
            $error = new ErrorView('Проверьте данные');
        } else {
            // The debug page is more useful in development.
            if ($this->debug) {
                return;
            }
            // The response stops the event before the listener of Symfony that writes the log.
            $this->logger->critical('REST API failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $status = 500;
            $error = new ErrorView('Ошибка сервера. Повторите запрос.');
        }
        $event->setResponse(new JsonResponse(['error' => $error->error, 'violations' => (object) $error->violations], $status, $headers));
    }

    private function describe(HttpExceptionInterface $e): ErrorView
    {
        $previous = $e->getPrevious();
        if ($previous instanceof ValidationFailedException) {
            $violations = [];
            foreach ($previous->getViolations() as $violation) {
                $violations[$violation->getPropertyPath()] = (string) $violation->getMessage();
            }

            return new ErrorView('Проверьте данные', $violations);
        }

        return new ErrorView(match ($e->getStatusCode()) {
            400 => 'Некорректный JSON',
            401 => 'Нужен вход',
            403 => ApiException::DENIED,
            404 => $e->getMessage() && !str_contains($e->getMessage(), 'route') ? $e->getMessage() : 'Не найдено',
            405 => 'Метод не поддерживается',
            415 => 'Нужен Content-Type: application/json',
            422 => 'Проверьте данные',
            default => $e->getMessage() ?: 'Ошибка запроса',
        });
    }
}
