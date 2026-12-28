<?php

namespace App\Api;

use App\Domain\Actor;
use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use App\Entity\AuditLog;
use App\Entity\SeatHold;
use App\Entity\Ticket;
use App\Entity\User;
use App\Exception\ApiException;
use App\Service\Administration;
use App\Service\Authentication;
use App\Service\Booking;
use App\Service\Captcha;
use App\Service\Holds;
use App\Service\Notifier;
use App\Service\Schedule;
use App\Service\SettingsProvider;
use App\Service\SiteContent;
use App\Service\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Runs one action of the JSON API: access check, transaction, audit record. */
final readonly class ApiHandler
{
    private const array GUEST = ['read', 'challenge', 'logout', 'resend'];
    private const array EMPLOYEE = ['password', 'verify', 'issue', 'board', 'check', 'absence', 'reserve', 'releaseHold', 'export', 'rebook'];

    /** Actions that change seats of known dates and can run in parallel with other dates. */
    private const array SHARED = ['book', 'issue', 'move', 'rebook', 'respond', 'cancel', 'board', 'absence', 'resend', 'reserve', 'releaseHold', 'export', 'unboard'];
    private const array EXCLUSIVE = [
        'create', 'batch', 'delay', 'vehicle', 'template', 'rule', 'approve', 'offer',
        'limits', 'content', 'site', 'doc', 'staff', 'messages', 'settings',
    ];

    /** Actions with a client request id: the second identical request changes nothing. */
    private const array ONCE = [
        'reserve', 'approve', 'releaseHold', 'absence', 'create', 'batch', 'delay', 'vehicle', 'template', 'rule', 'respond',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private Transaction $transaction,
        private Authentication $authentication,
        private Captcha $captcha,
        private Booking $booking,
        private Holds $holds,
        private Schedule $schedule,
        private Administration $administration,
        private SiteContent $content,
        private SettingsProvider $settings,
        private Notifier $notifier,
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
    ) {
    }

    public static function isAllowed(Portal $portal, string $action): bool
    {
        return \in_array($action, match ($portal) {
            Portal::Passenger => [...self::GUEST, 'code', 'verify', 'book', 'move', 'rebook', 'respond', 'cancel'],
            // Employees work in EasyAdmin, which calls the services itself.
            Portal::Staff => [],
            Portal::Admin => [...self::GUEST, ...self::EMPLOYEE, ...self::EXCLUSIVE, 'cancel', 'unboard', 'preview'],
        }, true);
    }

    public function handle(string $action, Payload $data, Actor $actor, ?string $sessionToken): ActionResult
    {
        if (\in_array($action, self::SHARED, true)) {
            return $this->runShared($action, $data, $actor);
        }
        if (\in_array($action, self::EXCLUSIVE, true)) {
            return $this->transaction->exclusive(fn () => $this->perform($action, $data, $actor));
        }
        if ('preview' === $action) {
            $this->transaction->exclusive(fn () => $this->perform('create', $data, $actor, false), commit: false);

            return new ActionResult();
        }
        if ('check' === $action) {
            return ActionResult::ticket($this->booking->check($actor, $data->required('token')));
        }

        return $this->handleSession($action, $data, $actor, $sessionToken);
    }

    private function handleSession(string $action, Payload $data, Actor $actor, ?string $sessionToken): ActionResult
    {
        $portal = $actor->portal;
        switch ($action) {
            case 'read':
                return new ActionResult();
            case 'challenge':
                return new ActionResult(['challenge' => $this->captcha->create(
                    $portal,
                    CaptchaPurpose::tryFrom($data->string('purpose', default: 'code')) ?? throw new ApiException('Неверное назначение кода'),
                )], withView: false);
            case 'logout':
                $this->authentication->logout($sessionToken);
                $result = new ActionResult(loggedOut: true);
                break;
            case 'code':
                $this->verifyCaptcha($data, $portal, CaptchaPurpose::Code);
                $code = $this->authentication->requestCode($this->email($data), $data->bool('terms'), $data->bool('policy'), $data->string('version'));
                $result = new ActionResult($code ? ['code' => $code] : []);
                break;
            case 'verify':
                $result = new ActionResult(account: $this->authentication->loginByCode($portal, $data->email(), $data->string('code', 10))->account);
                break;
            case 'password':
                $this->verifyCaptcha($data, $portal, CaptchaPurpose::Password);
                $login = $this->authentication->loginByPassword($portal, $data->email(), $data->string('password', 128));
                $result = new ActionResult($login->account ? [] : ['next' => 'code', 'code' => $login->code], account: $login->account);
                break;
            default:
                throw new ApiException('Неизвестная операция');
        }
        $this->audit($action, $data, 'logout' === $action ? $actor->email : $data->email(), $result);
        $this->em->flush();

        return $result;
    }

    private function runShared(string $action, Payload $data, Actor $actor): ActionResult
    {
        return $this->transaction->shared(
            fn () => match ($action) {
                'book', 'issue', 'reserve' => [$data->key()->date],
                'move', 'rebook' => [$this->ticketDate('number', $data->string('id')), $data->key()->date],
                'respond', 'cancel', 'absence', 'resend', 'unboard' => [$this->ticketDate('number', $data->string('id'))],
                'board' => [$this->ticketDate('token', $data->string('token'))],
                'releaseHold' => [$this->holdDate($data->string('id'))],
                'export' => [],
            },
            fn () => $this->perform($action, $data, $actor),
        );
    }

    private function perform(string $action, Payload $data, Actor $actor, bool $claim = true): ActionResult
    {
        if ($claim && \in_array($action, self::ONCE, true) && !$this->claimRequest($action, $data->uuid('request'), $actor)) {
            return new ActionResult();
        }
        $entity = match ($action) {
            'book' => $this->booking->book($actor, $data->key(), $data->int('n', 1), $data->string('source', 200), $data->uuid('req')),
            'issue' => $this->issue($data, $actor),
            'move' => $this->booking->acceptOffer($actor, $this->ticket($data, $actor), $data->key(), $data->uuid('req')),
            'rebook' => $this->booking->rebook($actor, $this->ticket($data, $actor), $data->key(), $data->uuid('req')),
            'board' => $this->booking->board($actor, $data->required('token'), $data->int('n', 1), $data->int('used')),
            'respond' => $this->booking->declineOffer($actor, $this->ticket($data, $actor)),
            'offer' => $this->booking->offer($actor, $this->ticket($data, $actor), $data->key()),
            'cancel' => $this->booking->cancel($actor, $this->ticket($data, $actor)),
            'unboard' => $this->booking->undoBoarding($actor, $this->ticket($data, $actor)),
            'absence' => $this->booking->markAbsent($actor, $this->ticket($data, $actor), $data->int('used')),
            'resend' => $this->booking->resend($actor, $this->ticket($data, $actor), $data->string('token')),
            'reserve' => $this->holds->request($actor, $data->key(), $data->int('n', 1), $this->instant($data), $data->string('reason', 500)),
            'approve' => $this->holds->decide($actor, $this->hold($data), $data->bool('yes')),
            'releaseHold' => $this->holds->release($actor, $this->hold($data)),
            'create' => $this->schedule->create($actor, $data->children('items', 200, 'От 1 до 200 отправлений'), $data->bool('publish')),
            'batch' => $this->schedule->change($actor, $data->strings('keys', 1, 2000, 30, 'Выберите рейсы'), $data->child('patch')),
            'delay' => $this->schedule->move($actor, $data->key(), $data->key('target')),
            'vehicle' => $this->schedule->saveVehicle($actor, $data->child('vehicle')),
            'template' => $this->administration->saveTemplate($actor, $data),
            'rule' => $this->administration->saveRule($actor, $data),
            'limits' => $this->administration->saveLimits($actor, $data),
            'staff' => $this->administration->saveEmployee($actor, $data->child('member')),
            'messages' => $this->administration->saveSubjects($actor, $data),
            'content' => $this->administration->savePoint($actor, $data),
            'site' => $this->content->save($actor, $data),
            'doc' => $this->administration->saveDocument($actor, $data),
            'settings' => $this->administration->saveTicketSettings($actor, $data),
            'export' => ApiException::unless($actor->canExport()),
        };
        $result = $entity instanceof Ticket ? ActionResult::ticket($entity) : new ActionResult(entity: $entity);
        $this->audit($action, $data, $actor->email ?? $data->string('email', 180), $result);

        return $result;
    }

    /** The email is optional: a passenger without one gets the QR code on paper or on the screen. */
    private function issue(Payload $data, Actor $actor): Ticket
    {
        $email = '' === $data->string('email', 180) ? null : $this->email($data);
        ApiException::unless(null === $email || $data->bool('consent'), 'Подтвердите согласие пассажира на обработку почты');
        $source = $data->string('source', 60) ?: $this->settings->get()->officeSources()[0] ?? '';
        $created = !$this->em->getRepository(Ticket::class)->count(['requestId' => $data->uuid('req')]);
        $ticket = $this->booking->issue($actor, $email, $data->key(), $data->int('n', 1), $source, $data->uuid('req'), $data->string('hold') ?: null);
        if ($created && null !== $email) {
            $this->authentication->recordOfficeConsent($email, $this->em->getReference(User::class, $actor->userId));
        }

        return $ticket;
    }

    /** In demo mode people must not leave real addresses. */
    private function email(Payload $data): string
    {
        $email = $data->email();
        ApiException::unless(!$this->demo || preg_match('/^[a-z0-9._+-]{1,60}@example\.test$/D', $email), 'Только тестовые адреса @example.test');

        return $email;
    }

    private function verifyCaptcha(Payload $data, Portal $portal, CaptchaPurpose $purpose): void
    {
        ApiException::unless($data->has('captcha'), 'Проверьте код с картинки');
        $captcha = $data->child('captcha');
        $this->captcha->verify($captcha->string('id'), $captcha->string('answer', 4000), $portal, $purpose);
    }

    private function ticket(Payload $data, Actor $actor): Ticket
    {
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['number' => $data->string('id')]);
        // The answer must not show that the ticket of another passenger exists. The token of the ticket gives access to a copy.
        ApiException::unless(
            $ticket && ($actor->isEmployee() || $actor->owns($ticket) || hash_equals($ticket->token, $data->string('token'))),
            'Билет не найден',
        );

        return $ticket;
    }

    private function hold(Payload $data): SeatHold
    {
        return $this->em->find(SeatHold::class, $data->string('id')) ?? throw new ApiException('Резерв не найден');
    }

    private function instant(Payload $data): \DateTimeImmutable
    {
        // Milliseconds of JavaScript, up to the year 2100.
        return new \DateTimeImmutable('@'.intdiv($data->int('until', 0, 4_102_444_800_000), 1000));
    }

    private function ticketDate(string $column, string $value): ?string
    {
        return $this->em->getConnection()->fetchOne(
            "SELECT d.service_date FROM ticket t JOIN departure d ON d.id = t.departure_id WHERE t.$column = ?",
            [$value],
        ) ?: null;
    }

    private function holdDate(string $id): ?string
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT d.service_date FROM seat_hold h JOIN departure d ON d.id = h.departure_id WHERE h.id = ?',
            [$id],
        ) ?: null;
    }

    private function claimRequest(string $action, string $requestId, Actor $actor): bool
    {
        return 1 === $this->em->getConnection()->executeStatement(
            'INSERT INTO processed_operation (hash, created_at) VALUES (?, ?) ON CONFLICT DO NOTHING',
            [hash('sha256', $actor->email.'|'.$action.'|'.$requestId), gmdate('Y-m-d H:i:s')],
        );
    }

    private function audit(string $action, Payload $data, ?string $email, ActionResult $result): void
    {
        $all = $data->all();
        $member = \is_array($all['member'] ?? null) ? array_diff_key($all['member'], ['password' => true]) : null;
        $object = $all['id'] ?? $result->data['item']['id'] ?? $all['key'] ?? $all['report'] ?? $all['section'] ?? $member['email'] ?? $all['vehicle']['name'] ?? '';
        $details = $all['patch'] ?? $member ?? $all['vehicle'] ?? $all['keys']
            ?? (\is_array($all['items'] ?? null) ? array_column($all['items'], 'key') : null)
            ?? $all['target'] ?? $all['n'] ?? $all['key'] ?? '';
        $this->em->persist(new AuditLog(
            $email ?: 'Гость',
            $action,
            mb_substr(\is_scalar($object) ? (string) $object : '', 0, 200),
            mb_substr((string) json_encode($details, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
    }
}
