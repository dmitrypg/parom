<?php

namespace App\Logger;

use App\Entity\Client;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/** Saves errors to the table error_log. The usual log stays, so an error is not lost when the database is down. */
final class DatabaseHandler extends AbstractProcessingHandler
{
    private const int MAX_TEXT = 20_000;

    /** @param \Closure(): Connection $connection */
    public function __construct(
        // Closures, because these services use the logger themselves.
        #[AutowireServiceClosure('doctrine.dbal.default_connection')]
        private readonly \Closure $connection,
        #[AutowireServiceClosure('security.token_storage')]
        private readonly \Closure $tokens,
        private readonly RequestStack $requests,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct(Level::Error);
    }

    protected function write(LogRecord $record): void
    {
        $error = $record->context['exception'] ?? null;
        if ($error instanceof HandlerFailedException) {
            $error = $error->getPrevious() ?? $error;
        }
        // Answers such as 404 and 422 are not failures of the application.
        if ($error instanceof HttpExceptionInterface && $error->getStatusCode() < 500) {
            return;
        }
        try {
            $this->save($record, $error instanceof \Throwable ? $error : null);
        } catch (\Throwable) {
            // A failure of the log must not break the request.
        }
    }

    private function save(LogRecord $record, ?\Throwable $error): void
    {
        $row = [
            'created_at' => $record->datetime->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'level' => $record->level->getName(),
            'type' => $error ? mb_substr(get_debug_type($error), 0, 255) : '',
            'message' => $this->text($error?->getMessage() ?? $this->interpolate($record)),
            'place' => $error ? mb_substr($this->origin($error), 0, 500) : '',
            'source' => mb_substr(Redactor::clean($this->source()), 0, 500),
            'account' => $this->account(),
            'trace' => $error ? $this->text($this->trace($error)) : '',
        ];
        // Own connection: a transaction that failed would take the row with it.
        $connection = DriverManager::getConnection(($this->connection)()->getParams());
        try {
            $connection->insert('error_log', $row);
        } finally {
            $connection->close();
        }
    }

    private function text(string $text): string
    {
        return mb_substr(Redactor::clean($text), 0, self::MAX_TEXT);
    }

    private function interpolate(LogRecord $record): string
    {
        $values = [];
        foreach ($record->context as $key => $value) {
            if (\is_scalar($value) || $value instanceof \Stringable) {
                $values['{'.$key.'}'] = (string) $value;
            }
        }

        return strtr($record->message, $values);
    }

    private function source(): string
    {
        if ($request = $this->requests->getMainRequest()) {
            // The query can hold personal data, so it is left out.
            return $request->getMethod().' '.$request->getPathInfo();
        }

        return 'cli' === \PHP_SAPI ? 'console '.($_SERVER['argv'][1] ?? '') : '';
    }

    private function account(): string
    {
        $user = ($this->tokens)()->getToken()?->getUser();

        return match (true) {
            $user instanceof User => 'user '.$user->id,
            $user instanceof Client => 'client '.$user->id,
            default => '',
        };
    }

    /** The arguments of the calls are left out: they can hold passwords and emails. */
    private function trace(\Throwable $error): string
    {
        $lines = [];
        foreach ($error->getTrace() as $i => $call) {
            $lines[] = \sprintf('#%d %s %s%s%s()', $i, $this->place($call['file'] ?? '[internal]', $call['line'] ?? 0), $call['class'] ?? '', $call['type'] ?? '', $call['function']);
        }
        if ($previous = $error->getPrevious()) {
            $lines[] = '';
            $lines[] = 'Причина: '.get_debug_type($previous).': '.$previous->getMessage();
            $lines[] = $this->place($previous->getFile(), $previous->getLine());
            $lines[] = $this->trace($previous);
        }

        return implode("\n", $lines);
    }

    /** The nearest line of the project: many errors are thrown inside a library. */
    private function origin(\Throwable $error): string
    {
        foreach ([['file' => $error->getFile(), 'line' => $error->getLine()], ...$error->getTrace()] as $call) {
            if (str_starts_with($call['file'] ?? '', $this->projectDir.'/src/')) {
                return $this->place($call['file'], $call['line'] ?? 0);
            }
        }

        return $this->place($error->getFile(), $error->getLine());
    }

    private function place(string $file, int $line): string
    {
        return str_replace($this->projectDir.'/', '', $file).($line ? ':'.$line : '');
    }
}
