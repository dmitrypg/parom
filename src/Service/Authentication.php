<?php

namespace App\Service;

use App\Domain\NotificationKind;
use App\Domain\Portal;
use App\Domain\Right;
use App\Domain\Role;
use App\Entity\Client;
use App\Entity\Consent;
use App\Entity\SiteDocument;
use App\Entity\User;
use App\Entity\UserSession;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Clients sign in with an emailed code, employees with a password.
 * Administrators also confirm the password with an emailed code.
 */
final readonly class Authentication
{
    public const int SESSION_SECONDS = 3600;
    public const int MIN_PASSWORD = 10;
    private const int CODE_SECONDS = 300;
    private const int CODE_PAUSE_SECONDS = 15;
    private const int MAX_ATTEMPTS = 5;
    private const string LOCK = '+15 minutes';
    private const string WRONG_PASSWORD = 'Неверная почта или пароль';

    public function __construct(
        private EntityManagerInterface $em,
        private Notifier $notifier,
        private RoleResolver $roles,
        private UserPasswordHasherInterface $hasher,
        private JWTEncoderInterface $jwt,
        #[Target('login_code_email')]
        private RateLimiterFactoryInterface $codesPerEmail,
        #[Autowire('%kernel.secret%')]
        private string $secret,
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
        #[Autowire('%env(STAFF_SECRET)%')]
        private string $staffSecret,
        #[Autowire('%env(ADMIN_SECRET)%')]
        private string $adminSecret,
    ) {
    }

    /** Consent to the current documents. */
    public function recordConsent(string $email, bool $terms, bool $policy, string $version): void
    {
        [$termsDocument, $policyDocument] = $this->documents();
        ApiException::unless($terms && $policy && $version === $termsDocument->version.','.$policyDocument->version, 'Для регистрации подтвердите согласия с актуальными документами');
        $this->em->persist(new Consent($email, $termsDocument->version, $policyDocument->version));
    }

    /** The passenger gave the consent to an employee at the ticket office. */
    public function recordOfficeConsent(string $email, User $employee): void
    {
        [$termsDocument, $policyDocument] = $this->documents();
        $this->em->persist(new Consent($email, $termsDocument->version, $policyDocument->version, $employee));
    }

    /** @return string|null the code, only in demo mode without mail delivery */
    public function requestCode(string $email, bool $terms, bool $policy, string $version): ?string
    {
        $client = $this->findClient($email);
        ApiException::unless(!$client?->blocked, 'Доступ заблокирован');

        return $this->em->wrapInTransaction(function () use ($email, $client, $terms, $policy, $version): ?string {
            if (!$client) {
                $this->recordConsent($email, $terms, $policy, $version);
            }

            return $this->sendCode(Portal::Passenger, $email);
        });
    }

    public function loginByCode(Portal $portal, string $email, string $code): LoginResult
    {
        $connection = $this->em->getConnection();
        $key = [$portal->value, $email, $this->at(-self::CODE_SECONDS)];
        // The attempt is counted before the check, so parallel requests cannot get more attempts.
        $counted = $connection->executeStatement(
            'UPDATE login_code SET attempts = attempts + 1 WHERE portal = ? AND email = ? AND created_at > ? AND attempts < ?',
            [...$key, self::MAX_ATTEMPTS],
        );
        // The delete works once, so one code cannot open two sessions.
        ApiException::unless(1 === $counted && 1 === $connection->executeStatement(
            'DELETE FROM login_code WHERE portal = ? AND email = ? AND created_at > ? AND code_hash = ?',
            [...$key, $this->hashCode($email, $code)],
        ), 'Неверный или просроченный код');

        if (Portal::Passenger === $portal) {
            return new LoginResult($this->enterClient($email));
        }
        $user = $this->findUser($email);
        ApiException::unless($user && !$user->blocked && !$user->deleted && null !== $this->roles->roleOf($user, $portal));
        $user->lastLoginAt = new \DateTimeImmutable();
        $this->em->flush();

        return new LoginResult($user);
    }

    public function loginByPassword(Portal $portal, string $email, #[\SensitiveParameter] string $password): LoginResult
    {
        if ($this->roles->isDemoAccount($email)) {
            return new LoginResult($this->enterDemo($portal, $email, $password));
        }
        $user = $this->findUser($email);
        if (!$user?->passwordHash || null === $this->roles->roleOf($user, $portal)) {
            // The same work as for a real account, so the response time does not show which emails exist.
            $this->hasher->hashPassword(new User($email), $password);
            throw new ApiException(self::WRONG_PASSWORD);
        }
        ApiException::unless(!$user->lockedUntil || $user->lockedUntil <= new \DateTimeImmutable(), 'Слишком много ошибок. Повторите вход через 15 минут.');
        if (!$this->hasher->isPasswordValid($user, $password)) {
            $this->countFailure($user);
            throw new ApiException(self::WRONG_PASSWORD);
        }
        ApiException::unless(!$user->blocked && !$user->deleted, 'Доступ заблокирован');
        $user->failedLogins = 0;
        $user->lockedUntil = null;
        if ($this->hasher->needsRehash($user)) {
            $user->passwordHash = $this->hasher->hashPassword($user, $password);
        }
        if ($user->role->isAdmin()) {
            return $this->em->wrapInTransaction(fn () => new LoginResult(null, $this->sendCode($portal, $email)));
        }
        $user->lastLoginAt = new \DateTimeImmutable();
        $this->em->flush();

        return new LoginResult($user);
    }

    public function setPassword(User $user, #[\SensitiveParameter] string $password): void
    {
        ApiException::unless(mb_strlen($password) >= self::MIN_PASSWORD, 'Пароль не короче '.self::MIN_PASSWORD.' символов');
        $user->passwordHash = $this->hasher->hashPassword($user, $password);
        $user->failedLogins = 0;
        $user->lockedUntil = null;
        ++$user->tokenVersion;
    }

    /** @return string value of the cookie for the pages */
    public function openSession(User|Client $account, Portal $portal): string
    {
        $token = bin2hex(random_bytes(32));
        $session = new UserSession();
        $session->tokenHash = self::hashToken($token);
        $session->user = $account instanceof User ? $account : null;
        $session->client = $account instanceof Client ? $account : null;
        $session->portal = $portal;
        $session->expiresAt = new \DateTimeImmutable('+'.self::SESSION_SECONDS.' seconds');
        $this->em->persist($session);
        $this->em->flush();

        return $token;
    }

    /** @return string JWT for the REST API */
    public function issueToken(User|Client $account): string
    {
        return $this->jwt->encode([
            'sub' => (string) $account->id,
            'type' => $account instanceof User ? Portal::Staff->value : Portal::Passenger->value,
            'ver' => $account->tokenVersion,
            'exp' => time() + self::SESSION_SECONDS,
        ]);
    }

    public function logout(?string $token): void
    {
        if ($token) {
            $this->em->getConnection()->delete('user_session', ['token_hash' => self::hashToken($token)]);
        }
    }

    /** A single JWT cannot be revoked, so this ends all of them. */
    public function revokeTokens(User|Client $account): void
    {
        ++$account->tokenVersion;
        $this->em->flush();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function enterClient(string $email): Client
    {
        $client = $this->findClient($email);
        ApiException::unless(!$client?->blocked, 'Доступ заблокирован');
        if (!$client) {
            $client = new Client($email);
            $this->em->persist($client);
        }
        $client->lastLoginAt = new \DateTimeImmutable();
        $this->em->flush();
        // Tickets that an employee made out before the first login.
        $this->em->getConnection()->executeStatement('UPDATE ticket SET client_id = ? WHERE email = ? AND client_id IS NULL', [$client->id, $email]);

        return $client;
    }

    /** Each staff portal has its own password on the server. */
    private function enterDemo(Portal $portal, string $email, #[\SensitiveParameter] string $password): User
    {
        $secret = Portal::Admin === $portal ? $this->adminSecret : $this->staffSecret;
        ApiException::unless('' !== $secret && hash_equals($secret, $password), self::WRONG_PASSWORD);
        $user = $this->findUser($email);
        ApiException::unless(!$user?->blocked && !$user?->deleted, 'Доступ заблокирован');
        if (!$user) {
            $user = new User($email);
            $user->role = Role::Owner;
            $user->rights = Right::values();
            $this->em->persist($user);
        }
        $user->lastLoginAt = new \DateTimeImmutable();
        $this->em->flush();

        return $user;
    }

    private function countFailure(User $user): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE "user" SET
                locked_until = CASE WHEN failed_logins + 1 >= ? THEN CAST(? AS TIMESTAMP) END,
                failed_logins = CASE WHEN failed_logins + 1 >= ? THEN 0 ELSE failed_logins + 1 END
             WHERE id = ?',
            [self::MAX_ATTEMPTS, gmdate('Y-m-d H:i:s', strtotime(self::LOCK)), self::MAX_ATTEMPTS, $user->id],
        );
    }

    private function sendCode(Portal $portal, string $email): ?string
    {
        ApiException::unless($this->demo || $this->notifier->isDeliveryEnabled(), 'Отправка писем ещё не подключена');
        $code = (string) random_int(100_000, 999_999);
        $connection = $this->em->getConnection();
        $saved = $connection->executeStatement(
            'UPDATE login_code SET code_hash = ?, attempts = 0, created_at = ? WHERE portal = ? AND email = ? AND created_at <= ?',
            [$this->hashCode($email, $code), $this->at(), $portal->value, $email, $this->at(-self::CODE_PAUSE_SECONDS)],
        ) ?: $connection->executeStatement(
            'INSERT INTO login_code (portal, email, code_hash, attempts, created_at) VALUES (?, ?, ?, 0, ?) ON CONFLICT DO NOTHING',
            [$portal->value, $email, $this->hashCode($email, $code), $this->at()],
        );
        ApiException::unless($saved > 0, 'Запросите код через '.self::CODE_PAUSE_SECONDS.' секунд');
        ApiException::unless($this->codesPerEmail->create($email)->consume()->isAccepted(), 'На эту почту уже отправлено 5 кодов за час. Повторите позже.');
        $delivered = $this->notifier->isDeliveryEnabled();
        $this->notifier->notify($email, NotificationKind::LoginCode, info: $delivered ? $code : '');

        return $delivered ? null : $code;
    }

    /** @return list<SiteDocument> terms and privacy policy */
    private function documents(): array
    {
        return $this->em->getRepository(SiteDocument::class)->findBy([], ['position' => 'ASC'], 2);
    }

    private function findUser(string $email): ?User
    {
        return $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    private function findClient(string $email): ?Client
    {
        return $this->em->getRepository(Client::class)->findOneBy(['email' => $email]);
    }

    private function hashCode(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, $this->secret);
    }

    private function at(int $shift = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $shift);
    }
}
