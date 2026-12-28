<?php

namespace App\Service;

use App\Api\Payload;
use App\Domain\Actor;
use App\Domain\HoldStatus;
use App\Domain\NotificationKind;
use App\Domain\Right;
use App\Domain\Role;
use App\Entity\BoardingPoint;
use App\Entity\Client;
use App\Entity\Direction;
use App\Entity\LimitRule;
use App\Entity\NotificationTemplate;
use App\Entity\ScheduleTemplate;
use App\Entity\SeatHold;
use App\Entity\Settings;
use App\Entity\SiteDocument;
use App\Entity\TransportType;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Limits, employees and site content. Every method must run inside App\Service\Transaction::exclusive(). */
final readonly class Administration
{
    private const array RESERVED_EMAILS = ['owner@example.test', 'manager@example.test', 'crew@example.test', 'demo@example.test'];
    public const int MAX_PDF = 240_000;

    public function __construct(
        private EntityManagerInterface $em,
        private DepartureFinder $departures,
        private AvailabilityCalculator $availability,
        private SettingsProvider $settings,
        private Authentication $authentication,
    ) {
    }

    public function saveLimits(Actor $actor, Payload $data): void
    {
        ApiException::unless($actor->can(Right::Operations));
        $settings = $this->settings->get();
        $settings->dayLimit = $data->int('day');
        foreach (['dir' => Direction::class, 'limits' => TransportType::class] as $field => $class) {
            $rows = $this->em->getRepository($class)->findBy([], ['id' => 'ASC']);
            foreach ($data->ints($field, \count($rows), \count($rows)) as $i => $limit) {
                $rows[$i]->dayLimit = $limit;
            }
        }
        $settings->maxGroup = $data->int('max', 1);
        $settings->ticketsPerEmail = $data->int('user', 1);
        $settings->ticketsPerDeparture = $data->int('trip', 1);
        $settings->openDays = $data->int('open', 0, 365, 'Открытие продажи — не более 365 дней');
        $settings->closeMinutes = $data->int('close');
        $settings->staffQuota = $data->int('quota');
        $settings->releaseMinutes = $data->int('release');
        $this->refreshOpenHolds($settings);
        $this->availability->assertUpcomingLoadFits();
    }

    public function refreshOpenHolds(Settings $settings): void
    {
        foreach ($this->em->getRepository(SeatHold::class)->findBy(['status' => [HoldStatus::Active, HoldStatus::Pending]]) as $hold) {
            $hold->refreshExpiry($settings);
        }
    }

    public function assertSettings(Settings $settings): void
    {
        $settings->siteTitle = trim($settings->siteTitle);
        $settings->siteDescription = trim($settings->siteDescription);
        $settings->mailIntro = trim($settings->mailIntro);
        $settings->mailSignature = trim($settings->mailSignature);
        $settings->ticketTitle = trim($settings->ticketTitle);
        ApiException::unless('' !== $settings->siteTitle && mb_strlen($settings->siteTitle) <= 200 && !str_contains($settings->siteTitle, "\0"), 'Заполните название сайта');
        ApiException::unless(mb_strlen($settings->siteDescription) <= 300 && !str_contains($settings->siteDescription, "\0"), 'Слишком длинное описание сайта');
        ApiException::unless(mb_strlen($settings->mailIntro) <= 1000 && !str_contains($settings->mailIntro, "\0"), 'Слишком длинное вступление письма');
        ApiException::unless(mb_strlen($settings->mailSignature) <= 1000 && !str_contains($settings->mailSignature, "\0"), 'Слишком длинная подпись письма');
        ApiException::unless('' !== $settings->ticketTitle && mb_strlen($settings->ticketTitle) <= 100 && !str_contains($settings->ticketTitle, "\0"), 'Заполните заголовок билета');
        $sources = [];
        foreach ($settings->sources as $source) {
            ApiException::unless(\is_string($source), 'Укажите источники');
            $source = trim($source);
            if ('' === $source) {
                continue;
            }
            ApiException::unless(mb_strlen($source) <= 60 && !str_contains($source, "\0"), 'Укажите источники');
            $sources[] = $source;
        }
        ApiException::unless([] !== $sources && \count($sources) <= 50, 'Укажите источники');
        $settings->sources = $sources;
        $this->assertLimit($settings->dayLimit);
        $this->assertLimit($settings->maxGroup, 1);
        $this->assertLimit($settings->ticketsPerEmail, 1);
        $this->assertLimit($settings->ticketsPerDeparture, 1);
        $this->assertLimit($settings->movesPerDay, 1);
        $this->assertLimit($settings->copiesPerDay, 1);
        $this->assertLimit($settings->codesPerHour, 1);
        ApiException::unless($settings->openDays >= 0 && $settings->openDays <= 365, 'Открытие продажи — не более 365 дней');
        $this->assertLimit($settings->closeMinutes);
        $this->assertLimit($settings->staffQuota);
        $this->assertLimit($settings->releaseMinutes);
    }

    public function assertUpcomingLoadFits(bool $flush = true): void
    {
        $this->availability->assertUpcomingLoadFits($flush);
    }

    public function assertTemplate(NotificationTemplate $template): void
    {
        $template->subject = trim($template->subject);
        ApiException::unless('' !== $template->subject && mb_strlen($template->subject) <= 200 && !str_contains($template->subject, "\0"), 'Проверьте данные');
    }

    private function assertLimit(int $value, int $min = 0): void
    {
        ApiException::unless($value >= $min && $value <= 100_000, 'Проверьте данные');
    }

    public function saveRule(Actor $actor, Payload $data): ?LimitRule
    {
        ApiException::unless($actor->can(Right::Operations));
        if ($id = $data->string('id')) {
            if ($rule = $this->em->find(LimitRule::class, $id)) {
                $this->em->remove($rule);
            }

            return null;
        }
        $rule = new LimitRule();
        $rule->id = Uuid::v7()->toRfc4122();
        $rule->dateFrom = $data->date('d');
        $rule->dateTo = $data->date('end');
        ApiException::unless($rule->dateFrom <= $rule->dateTo, 'Проверьте период');
        $rule->direction = $data->bool('allR') ? null : $this->find(Direction::class, $data->direction());
        $rule->transport = $data->bool('allV') ? null : $this->find(TransportType::class, $data->transport());
        $rule->seatLimit = $data->int('limit');
        $this->em->persist($rule);
        $this->availability->assertUpcomingLoadFits();

        return $rule;
    }

    public function saveTemplate(Actor $actor, Payload $data): ScheduleTemplate
    {
        ApiException::unless($actor->can(Right::Operations));
        $values = $data->child('values');
        $template = new ScheduleTemplate();
        $template->id = Uuid::v7()->toRfc4122();
        $template->name = $data->required('name', 200);
        $template->vehicle = $this->em->getRepository(Vehicle::class)->findOneBy(['code' => $values->string('bus')])
            ?? throw new ApiException('Выберите транспорт');
        $template->weekdays = array_map(intval(...), $values->strings('days', 0, 7, 1));
        $template->times = preg_split('/[,;\s]+/', $values->required('times', 500), -1, \PREG_SPLIT_NO_EMPTY);
        ApiException::unless(
            array_all($template->weekdays, static fn (int $day) => $day <= 6)
            && array_all($template->times, static fn (string $time) => 1 === preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)),
            'Проверьте время рейса',
        );
        $template->capacity = $values->numeric('cap', 1);
        $template->seatLimit = $values->numeric('limit');
        $template->staffQuota = $values->numeric('quota');
        $template->closeMinutes = $values->numeric('close');
        $template->releaseMinutes = $values->numeric('release');
        $this->em->persist($template);

        return $template;
    }

    public function saveEmployee(Actor $actor, Payload $data): User|Client
    {
        ApiException::unless($actor->can(Right::People));
        $email = $data->email();
        ApiException::unless(!\in_array($email, self::RESERVED_EMAILS, true), 'Проверьте адрес');
        $roleLabel = $data->string('role');
        $role = array_find([Role::Staff, Role::Admin], static fn (Role $r) => $r->label() === $roleLabel);
        ApiException::unless('' === $roleLabel || $role, 'Проверьте роль');
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$user && !$role) {
            return $this->saveClient($email, $data->bool('blocked'));
        }
        ApiException::unless(Role::Owner !== $user?->role, 'Владельца нельзя изменить в панели');
        ApiException::unless($actor->isOwner() || (Role::Admin !== $role && Role::Admin !== $user?->role));

        $user ??= new User($email);
        $user->role = $role;
        $user->blocked = $data->bool('blocked');
        $user->rights = array_values(array_intersect(Right::values(), $data->strings('rights', 0, \count(Right::cases()))));
        $user->direction = $this->find(Direction::class, $data->indexOrAll('r'));
        $user->transport = $this->find(TransportType::class, $data->indexOrAll('v'));
        $transports = $this->em->getRepository(TransportType::class)->count();
        $point = $data->indexOrAll('point', 100_000);
        $user->point = null === $point ? null : ($this->findPoint(intdiv($point, $transports), $point % $transports)
            ?? throw new ApiException('Точка посадки не найдена'));
        $user->departure = $data->string('key') ? $this->departures->find($data->key()) : null;
        ApiException::unless('' === $data->string('key') || $user->departure, 'Проверьте рейс');

        $password = $data->string('password', 128);
        if ('' !== $password) {
            $this->authentication->setPassword($user, $password);
        }
        ApiException::unless(null === $role || null !== $user->passwordHash, 'Задайте пароль для входа');
        ++$user->tokenVersion;

        $this->em->persist($user);
        $this->em->flush();
        $this->em->getConnection()->delete('user_session', ['user_id' => $user->id]);

        return $user;
    }

    public function saveSubjects(Actor $actor, Payload $data): void
    {
        ApiException::unless($actor->can(Right::Config));
        foreach (NotificationKind::cases() as $kind) {
            $this->em->find(NotificationTemplate::class, $kind)->subject = $data->child('messages')->required($kind->label(), 200);
        }
    }

    public function savePoint(Actor $actor, Payload $data): BoardingPoint
    {
        ApiException::unless($actor->can(Right::Config));
        $values = $data->strings('point', \count(BoardingPoint::FIELDS), \count(BoardingPoint::FIELDS));
        foreach (\array_slice($values, -2) as $url) {
            ApiException::unless('' === $url || preg_match('#^(https://|/(?!/))#', $url), 'Ссылка на фото должна начинаться с https://');
        }
        foreach ([100 => [5], 200 => [0], 300 => [1, 3, 4]] as $max => $indexes) {
            foreach ($indexes as $i) {
                ApiException::unless(mb_strlen($values[$i]) <= $max, 'Слишком длинный текст');
            }
        }
        $point = $this->findPoint($data->direction(), $data->transport());
        if (!$point) {
            // A direction or a transport type added later has no point yet.
            $point = new BoardingPoint($this->find(Direction::class, $data->direction()), $this->find(TransportType::class, $data->transport()), $values);
            $this->em->persist($point);
        }
        $point->fill($values);

        return $point;
    }

    public function saveDocument(Actor $actor, Payload $data): SiteDocument
    {
        ApiException::unless($actor->can(Right::Config));
        $document = $this->em->find(SiteDocument::class, $data->int('index'));
        $prefix = 'data:application/pdf;base64,';
        $url = $data->string('url', 330_000);
        $content = str_starts_with($url, $prefix) ? base64_decode(substr($url, \strlen($prefix)), true) : false;
        ApiException::unless($document instanceof SiteDocument && \is_string($content), 'Выберите PDF');
        $this->storeUploadedPdf($document, $data->required('name', 200), $content);

        return $document;
    }

    public function storeUploadedPdf(SiteDocument $document, string $name, string $content): void
    {
        $name = trim($name);
        ApiException::unless('' !== $name && mb_strlen($name) <= 200 && !str_contains($name, "\0"), 'Заполните название');
        ApiException::unless(str_starts_with($content, '%PDF') && \strlen($content) <= self::MAX_PDF, 'Выберите PDF');
        $document->name = $name;
        $document->content = $content;
        ++$document->version;
        $document->url = \sprintf('/documents/%d/%d.pdf', $document->position, $document->version);
    }

    public function saveTicketSettings(Actor $actor, Payload $data): void
    {
        ApiException::unless($actor->can(Right::Config));
        $settings = $this->settings->get();
        $settings->ticketTitle = $data->required('title', 100);
        $settings->sources = $data->strings('sources', 1, 50, 60, 'Укажите источники');
    }

    private function saveClient(string $email, bool $blocked): Client
    {
        $client = $this->em->getRepository(Client::class)->findOneBy(['email' => $email]) ?? throw new ApiException('Такого пассажира или сотрудника нет');
        $client->blocked = $blocked;
        ++$client->tokenVersion;
        $this->em->flush();
        $this->em->getConnection()->delete('user_session', ['client_id' => $client->id]);

        return $client;
    }

    /**
     * @template T of Direction|TransportType
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function find(string $class, ?int $index): ?object
    {
        return null === $index ? null : ($this->em->find($class, $class::idOf($index)) ?? throw new ApiException('Проверьте направление и транспорт'));
    }

    private function findPoint(int $direction, int $transport): ?BoardingPoint
    {
        return $this->em->getRepository(BoardingPoint::class)->findOneBy(['direction' => Direction::idOf($direction), 'transport' => TransportType::idOf($transport)]);
    }
}
