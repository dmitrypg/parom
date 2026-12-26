<?php

namespace App\Command;

use App\Domain\Right;
use App\Domain\Role;
use App\Entity\User;
use App\Exception\ApiException;
use App\Service\Authentication;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The panel cannot create the owner, so the first account is created here. */
#[AsCommand('app:user', 'Создаёт сотрудника или меняет ему роль и пароль')]
final readonly class UserCommand
{
    public function __construct(
        private EntityManagerInterface $em,
        private Authentication $authentication,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Почта')] string $email,
        #[Option('Роль: staff, admin или owner')] string $role = 'staff',
    ): int {
        $email = mb_strtolower(trim($email));
        $role = strtolower(trim($role));
        $selectedRole = Role::tryFrom(str_starts_with($role, 'role_') ? substr($role, 5) : $role);
        if (mb_strlen($email) > 180 || false === filter_var($email, \FILTER_VALIDATE_EMAIL) || null === $selectedRole) {
            $io->error('Проверьте почту и роль');

            return Command::INVALID;
        }
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User($email);
        $user->role = $selectedRole;
        $user->deleted = false;
        if (null === $user->id) {
            $user->rights = $selectedRole->isAdmin() ? Right::values() : [Right::Reports->value];
        }
        $password = (string) $io->askHidden('Пароль (пустой ввод создаст случайный)');
        $generated = '' === $password;
        $password = $generated ? bin2hex(random_bytes(16)) : $password;
        try {
            $this->authentication->setPassword($user, $password);
        } catch (ApiException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }
        $this->em->persist($user);
        $this->em->flush();
        $this->em->getConnection()->delete('user_session', ['user_id' => $user->id]);
        $io->success('Готово: '.$email.', '.mb_strtolower($user->role->label()).($generated ? '. Пароль: '.$password : ''));

        return Command::SUCCESS;
    }
}
