<?php

namespace App\Service;

use App\Domain\Right;
use App\Domain\Role;
use App\Entity\User;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;

/** Creates, updates, blocks and soft-deletes staff accounts for the EasyAdmin panel. */
final readonly class StaffAccounts
{
    public function __construct(
        private EntityManagerInterface $em,
        private Authentication $authentication,
    ) {
    }

    public function canManage(User $actor, User $target): bool
    {
        if (Role::Owner === $target->role || $actor->id === $target->id) {
            return false;
        }

        return Role::Owner === $actor->role || Role::Admin !== $target->role;
    }

    public function canBlock(User $actor, User $target): bool
    {
        return true === $actor->role?->isAdmin()
            && Role::Owner !== $target->role
            && $actor->id !== $target->id
            && !$target->deleted
            && !$target->blocked;
    }

    public function canUnblock(User $actor, User $target): bool
    {
        return true === $actor->role?->isAdmin() && !$target->deleted && $target->blocked;
    }

    /** @return array<string, Role> */
    public function roleChoices(User $actor): array
    {
        $choices = [Role::Staff->label() => Role::Staff];
        if (Role::Owner === $actor->role) {
            $choices[Role::Admin->label()] = Role::Admin;
        }

        return $choices;
    }

    public function create(User $actor, User $draft, string $password): User
    {
        $email = mb_strtolower(trim($draft->email));
        ApiException::unless(mb_strlen($email) <= 180 && false !== filter_var($email, \FILTER_VALIDATE_EMAIL), 'Проверьте почту');
        $this->assertRole($actor, $draft->role);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        ApiException::unless(null === $user || $user->deleted, 'Такая почта уже есть');
        if ($user) {
            ApiException::unless(Role::Owner !== $user->role, 'Владельца нельзя изменить в панели');
            ApiException::unless(Role::Owner === $actor->role || (Role::Admin !== $user->role && Role::Admin !== $draft->role), 'Администратора может назначить только владелец');
            $user->role = $draft->role;
        } else {
            $user = new User($email);
            $user->role = $draft->role;
            $this->em->persist($user);
        }
        $user->deleted = false;
        $user->blocked = false;
        $user->rights = $draft->role->isAdmin() ? Right::values() : [Right::Reports->value];
        $user->direction = $draft->direction;
        $user->transport = $draft->transport;
        $user->point = $draft->point;
        $user->departure = $draft->departure;
        $this->authentication->setPassword($user, $password);
        $this->save($user);

        return $user;
    }

    public function update(User $actor, User $user, ?string $password): void
    {
        ApiException::unless($this->canManage($actor, $user), Role::Owner === $user->role ? 'Владельца нельзя изменить в панели' : 'Нет доступа');
        $this->assertRole($actor, $user->role);
        if (null !== $password && '' !== $password) {
            $this->authentication->setPassword($user, $password);
        } else {
            ++$user->tokenVersion;
        }
        ApiException::unless(null !== $user->passwordHash, 'Задайте пароль для входа');
        $this->save($user);
    }

    public function delete(User $actor, User $user): void
    {
        ApiException::unless($this->canManage($actor, $user), Role::Owner === $user->role ? 'Владельца нельзя удалить' : 'Нет доступа');
        ApiException::unless(!$user->deleted, 'Пользователь уже удалён');
        $user->deleted = true;
        ++$user->tokenVersion;
        $this->save($user);
    }

    public function setBlocked(User $actor, User $user, bool $blocked): void
    {
        if ($blocked) {
            ApiException::unless($this->canBlock($actor, $user), Role::Owner === $user->role ? 'Владельца нельзя изменить в панели' : 'Нет доступа');
        } else {
            ApiException::unless($this->canUnblock($actor, $user), 'Нет доступа');
        }
        ApiException::unless(!$user->deleted, 'Сначала восстановите пользователя');
        ApiException::unless($user->blocked !== $blocked, $blocked ? 'Пользователь уже заблокирован' : 'Пользователь уже разблокирован');
        $user->blocked = $blocked;
        ++$user->tokenVersion;
        $this->save($user);
    }

    private function assertRole(User $actor, ?Role $role): void
    {
        ApiException::unless(\in_array($role, [Role::Staff, Role::Admin], true), 'Проверьте роль');
        ApiException::unless(Role::Owner === $actor->role || Role::Admin !== $role, 'Администратора может назначить только владелец');
    }

    private function save(User $user): void
    {
        $this->em->flush();
        if (null !== $user->id) {
            $this->em->getConnection()->delete('user_session', ['user_id' => $user->id]);
        }
        $user->plainPassword = null;
    }
}
