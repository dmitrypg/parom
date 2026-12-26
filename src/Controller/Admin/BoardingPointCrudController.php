<?php

namespace App\Controller\Admin;

use App\Entity\BoardingPoint;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<BoardingPoint> */
#[IsGranted('ROLE_ADMIN')]
final class BoardingPointCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return BoardingPoint::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Точка посадки')
            ->setEntityLabelInPlural('Точки посадки')
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['name', 'address']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('direction', 'Направление')->setRequired(true);
        yield AssociationField::new('transport', 'Вид транспорта')->setRequired(true);
        yield TextField::new('name', 'Название')->setRequired(true);
        yield TextField::new('address', 'Адрес')->setRequired(true);
        yield TextareaField::new('directions', 'Как добраться')->setRequired(true)->hideOnIndex();
        yield TextField::new('parking', 'Парковка')->setRequired(true)->hideOnIndex();
        yield TextField::new('parkingHours', 'Режим работы')->setRequired(true)->hideOnIndex();
        yield TextField::new('distance', 'Расстояние')->setRequired(true)->hideOnIndex();
        yield TextareaField::new('entrance', 'Въезд и проход')->setRequired(true)->hideOnIndex();
        yield TextField::new('photo', 'Фото посадки')->setRequired(false)->setHelp('Пусто, адрес https:// или путь от корня сайта.')->hideOnIndex();
        yield TextField::new('parkingPhoto', 'Фото парковки')->setRequired(false)->setHelp('Пусто, адрес https:// или путь от корня сайта.')->hideOnIndex();
        yield AssociationField::new('users', 'Сотрудники')->onlyOnDetail()->setCrudController(UserCrudController::class);
    }

    public function createEntity(string $entityFqcn): BoardingPoint
    {
        return new BoardingPoint();
    }
}
