<?php

namespace App\Controller\Admin;

use App\Entity\ErrorLog;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<ErrorLog> */
#[IsGranted('ROLE_ADMIN')]
final class ErrorLogCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return ErrorLog::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Ошибка')
            ->setEntityLabelInPlural('Ошибки')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['type', 'message', 'place', 'source', 'account'])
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
            ->add(DateTimeFilter::new('createdAt', 'Время'))
            ->add(TextFilter::new('type', 'Тип'))
            ->add(TextFilter::new('source', 'Запрос'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Номер')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Время')->setTimezone('Europe/Moscow');
        yield TextField::new('level', 'Уровень');
        yield TextField::new('source', 'Запрос');
        yield TextareaField::new('message', 'Сообщение');
        yield TextField::new('place', 'Место в коде');
        yield TextField::new('type', 'Тип')->hideOnIndex();
        yield TextField::new('account', 'Кто работал')->hideOnIndex();
        yield TextareaField::new('trace', 'Стек вызовов')->hideOnIndex();
    }
}
