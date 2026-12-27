<?php

namespace App\Controller\Admin;

use App\Domain\NotificationKind;
use App\Domain\NotificationState;
use App\Entity\Notification;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Notification> */
#[IsGranted('ROLE_ADMIN')]
final class NotificationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Notification::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Уведомление')
            ->setEntityLabelInPlural('Уведомления')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['recipient', 'subject', 'id'])
            ->setPaginatorPageSize(50);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('kind', 'Вид')->setChoices(self::kindChoices()))
            ->add(ChoiceFilter::new('state', 'Статус')->setChoices(self::stateChoices()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Номер')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Время')->setTimezone('Europe/Moscow');
        yield ChoiceField::new('kind', 'Вид')
            ->setChoices(self::kindChoices())
            ->formatValue(static fn (?NotificationKind $kind) => $kind?->label() ?? '');
        yield TextField::new('recipient', 'Получатель');
        yield TextField::new('subject', 'Тема');
        yield ChoiceField::new('state', 'Статус')
            ->setChoices(self::stateChoices())
            ->formatValue(static fn (?NotificationState $state) => $state?->label() ?? '');
        yield IntegerField::new('tries', 'Попытки');
    }

    /** @return array<string, string> */
    private static function kindChoices(): array
    {
        $choices = [];
        foreach (NotificationKind::cases() as $kind) {
            $choices[$kind->label()] = $kind->value;
        }

        return $choices;
    }

    /** @return array<string, string> */
    private static function stateChoices(): array
    {
        $choices = [];
        foreach (NotificationState::cases() as $state) {
            $choices[$state->label()] = $state->value;
        }

        return $choices;
    }
}
