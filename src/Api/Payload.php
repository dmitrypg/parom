<?php

namespace App\Api;

use App\Domain\DepartureKey;
use App\Domain\Moscow;
use App\Domain\Network;
use App\Exception\ApiException;
use Symfony\Component\Uid\Uuid;

/** Typed access to the JSON of a request. The set of fields depends on the action, so a single DTO is not possible. */
final readonly class Payload
{
    private const string INVALID = 'Проверьте данные';

    /** @param array<array-key, mixed> $data */
    public function __construct(private array $data)
    {
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 16);
        ApiException::unless(\is_array($data), 'Некорректный запрос');

        return new self($data);
    }

    /** @param array<string, mixed> $values */
    public function with(array $values): self
    {
        return new self($values + $this->data);
    }

    public function has(string $name): bool
    {
        return isset($this->data[$name]);
    }

    public function string(string $name, int $max = 160, string $default = ''): string
    {
        $value = $this->data[$name] ?? $default;
        // PostgreSQL does not store the zero character.
        ApiException::unless(\is_string($value) && mb_strlen($value) <= $max && !str_contains($value, "\0"), self::INVALID);

        return trim($value);
    }

    public function required(string $name, int $max = 160, string $message = self::INVALID): string
    {
        $value = $this->string($name, $max);
        ApiException::unless('' !== $value, $message);

        return $value;
    }

    public function int(string $name, int $min = 0, int $max = 100_000, string $message = self::INVALID): int
    {
        $value = $this->data[$name] ?? null;
        ApiException::unless(\is_int($value) && $value >= $min && $value <= $max, $message);

        return $value;
    }

    public function optionalInt(string $name, int $min = 0, int $max = 100_000): ?int
    {
        return $this->has($name) ? $this->int($name, $min, $max) : null;
    }

    /** Number from a form field, which the interface sends as text. */
    public function numeric(string $name, int $min = 0, int $max = 100_000): int
    {
        $value = $this->data[$name] ?? null;

        return new self([$name => \is_string($value) && ctype_digit($value) && \strlen($value) < 10 ? (int) $value : $value])->int($name, $min, $max);
    }

    public function bool(string $name): bool
    {
        return true === ($this->data[$name] ?? false);
    }

    public function uuid(string $name): string
    {
        $value = $this->string($name);
        ApiException::unless(Uuid::isValid($value) && 36 === \strlen($value), 'Нужен номер операции');

        return strtolower($value);
    }

    public function email(string $name = 'email'): string
    {
        $value = mb_strtolower($this->string($name, 180));
        ApiException::unless(false !== filter_var($value, \FILTER_VALIDATE_EMAIL), 'Проверьте почту');

        return $value;
    }

    public function key(string $name = 'key'): DepartureKey
    {
        return DepartureKey::parse($this->string($name));
    }

    public function date(string $name): string
    {
        $value = $this->string($name);
        ApiException::unless(Moscow::isDate($value), 'Проверьте маршрут и дату');

        return $value;
    }

    public function direction(string $name = 'r'): int
    {
        return $this->int($name, 0, \count(Network::DIRECTIONS) - 1, 'Проверьте маршрут и дату');
    }

    public function transport(string $name = 'v'): int
    {
        return $this->int($name, 0, \count(Network::TRANSPORTS) - 1, 'Проверьте маршрут и дату');
    }

    /** The interface sends -1 for "all". */
    public function indexOrAll(string $name, int $count): ?int
    {
        $value = $this->int($name, -1, $count - 1);

        return $value < 0 ? null : $value;
    }

    public function child(string $name): self
    {
        $value = $this->data[$name] ?? null;
        ApiException::unless(\is_array($value), self::INVALID);

        return new self($value);
    }

    /** @return list<self> */
    public function children(string $name, int $max, string $message, int $min = 1): array
    {
        $list = $this->rawList($name, $min, $max, $message);
        ApiException::unless(array_all($list, static fn ($item) => \is_array($item)), $message);

        return array_map(static fn (array $item) => new self($item), $list);
    }

    /** @return list<string> */
    public function strings(string $name, int $min, int $max, int $length = 1000, string $message = self::INVALID): array
    {
        $list = $this->rawList($name, $min, $max, $message);
        ApiException::unless(array_all($list, static fn ($item) => \is_string($item) && mb_strlen($item) <= $length), $message);

        return array_map(trim(...), $list);
    }

    /** @return list<int> */
    public function ints(string $name, int $min, int $max, int $maxValue = 100_000): array
    {
        $list = $this->rawList($name, $min, $max, 'Проверьте значения');
        ApiException::unless(array_all($list, static fn ($item) => \is_int($item) && $item >= 0 && $item <= $maxValue), 'Проверьте значения');

        return $list;
    }

    /** @return array<array-key, mixed> */
    public function all(): array
    {
        return $this->data;
    }

    /** @return list<mixed> */
    private function rawList(string $name, int $min, int $max, string $message): array
    {
        $list = $this->data[$name] ?? null;
        ApiException::unless(\is_array($list) && array_is_list($list) && \count($list) >= $min && \count($list) <= $max, $message);

        return $list;
    }
}
