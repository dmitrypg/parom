<?php

namespace App\Controller\Admin;

use App\Domain\Role;
use App\Entity\User;
use App\Exception\ApiException;
use App\Service\StaffAccounts;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<User> */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly StaffAccounts $accounts)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Сотрудник')
            ->setEntityLabelInPlural('Сотрудники')
            ->setDefaultSort(['deleted' => 'ASC', 'email' => 'ASC'])
            ->setSearchFields(['email'])
            ->setPaginatorPageSize(50);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(BooleanFilter::new('blocked', 'Заблокирован'))
            ->add(BooleanFilter::new('deleted', 'Удалён'));
    }

    public function configureActions(Actions $actions): Actions
    {
        $canManage = function (?User $user): bool {
            $actor = $this->getUser();

            return $user instanceof User && $actor instanceof User && $this->accounts->canManage($actor, $user);
        };
        $canBlock = function (?User $user): bool {
            $actor = $this->getUser();

            return $user instanceof User && $actor instanceof User && $this->accounts->canBlock($actor, $user);
        };
        $canUnblock = function (?User $user): bool {
            $actor = $this->getUser();

            return $user instanceof User && $actor instanceof User && $this->accounts->canUnblock($actor, $user);
        };

        $block = Action::new('block', 'Заблокировать')
            ->linkToCrudAction('block')
            ->displayIf($canBlock)
            ->askConfirmation('Пользователь не сможет войти, пока его не разблокируют.');
        $unblock = Action::new('unblock', 'Разблокировать')
            ->linkToCrudAction('unblock')
            ->displayIf($canUnblock);

        return $actions
            ->add(Crud::PAGE_INDEX, $block)
            ->add(Crud::PAGE_INDEX, $unblock)
            ->add(Crud::PAGE_DETAIL, $block)
            ->add(Crud::PAGE_DETAIL, $unblock)
            ->add(Crud::PAGE_EDIT, $block)
            ->add(Crud::PAGE_EDIT, $unblock)
            ->update(Crud::PAGE_INDEX, Action::EDIT, static fn (Action $action) => $action->displayIf($canManage))
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action) => $action
                ->displayIf(static fn (?User $user) => $canManage($user) && !$user->deleted)
                ->setHtmlAttributes(['data-action-confirmation-content' => 'Пользователь останется в списке и больше не сможет войти.']))
            ->update(Crud::PAGE_DETAIL, Action::EDIT, static fn (Action $action) => $action->displayIf($canManage))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action) => $action
                ->displayIf(static fn (?User $user) => $canManage($user) && !$user->deleted)
                ->setHtmlAttributes(['data-action-confirmation-content' => 'Пользователь останется в списке и больше не сможет войти.']))
            ->disable(Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        $actor = $this->getUser();
        yield IdField::new('id')->hideOnForm();
        yield EmailField::new('email', 'Почта')->setDisabled(Crud::PAGE_EDIT === $pageName);
        yield ChoiceField::new('role', 'Роль')
            ->setChoices($actor instanceof User ? $this->accounts->roleChoices($actor) : [])
            ->setRequired(true)
            ->formatValue(static fn (?Role $role) => $role?->label() ?? '');
        yield TextField::new('plainPassword', Crud::PAGE_NEW === $pageName ? 'Пароль' : 'Новый пароль')
            ->onlyOnForms()
            ->setFormType(PasswordType::class)
            ->setRequired(Crud::PAGE_NEW === $pageName)
            ->setFormTypeOption('attr', ['autocomplete' => 'new-password'])
            ->setHelp('Не короче 10 символов. Пустое поле при правке пароль не меняет.');
        yield BooleanField::new('blocked', 'Заблокирован')->renderAsSwitch(false)->hideOnForm();
        yield BooleanField::new('deleted', 'Удалён')->renderAsSwitch(false)->hideWhenCreating();
        yield AssociationField::new('direction', 'Направление')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Пустое значение: без ограничения.');
        yield AssociationField::new('transport', 'Вид транспорта')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Пустое значение: без ограничения.');
        yield AssociationField::new('point', 'Точка посадки')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Пустое значение: без ограничения.');
        yield AssociationField::new('departure', 'Рейс')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Пустое значение: без ограничения.');
        yield DateTimeField::new('createdAt', 'Создан')->hideOnForm();
        yield DateTimeField::new('lastLoginAt', 'Последний вход')->hideOnForm();
    }

    public function createEntity(string $entityFqcn): User
    {
        return new User('');
    }

    public function persistEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            $this->accounts->create($this->actor(), $entityInstance, (string) $entityInstance->plainPassword);
        } catch (ApiException $e) {
            $this->addFlash('danger', $e->getMessage());
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    public function updateEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            $this->accounts->update($this->actor(), $entityInstance, $entityInstance->plainPassword);
        } catch (ApiException $e) {
            $this->addFlash('danger', $e->getMessage());
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    public function deleteEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            $this->accounts->delete($this->actor(), $entityInstance);
        } catch (ApiException $e) {
            $this->addFlash('danger', $e->getMessage());
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    #[AdminRoute('/{id}/block')]
    public function block(AdminContext $context): RedirectResponse
    {
        return $this->toggleBlocked($context, true);
    }

    #[AdminRoute('/{id}/unblock')]
    public function unblock(AdminContext $context): RedirectResponse
    {
        return $this->toggleBlocked($context, false);
    }

    private function actor(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new UnprocessableEntityHttpException('Нет доступа');
        }

        return $user;
    }

    private function toggleBlocked(AdminContext $context, bool $blocked): RedirectResponse
    {
        $user = $context->getEntity()->getInstance();
        if (!$user instanceof User) {
            throw new UnprocessableEntityHttpException('Пользователь не найден');
        }
        try {
            $this->accounts->setBlocked($this->actor(), $user, $blocked);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return $this->redirect($this->container->get(AdminUrlGenerator::class)
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->generateUrl());
    }
}
