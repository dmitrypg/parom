<?php

namespace App\Controller\Admin;

use App\Entity\BoardingPoint;
use App\Entity\Direction;
use App\Entity\TransportType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Direction> */
#[IsGranted('ROLE_ADMIN')]
final class DirectionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Direction::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Направление')
            ->setEntityLabelInPlural('Направления')
            ->setDefaultSort(['prior' => 'DESC', 'id' => 'ASC'])
            ->setSearchFields(['name', 'from', 'to']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', 'Название')->hideOnForm();
        yield TextField::new('from', 'Откуда')->setRequired(true);
        yield TextField::new('to', 'Куда')->setRequired(true);
        yield IntegerField::new('prior', 'Приоритет')->setHelp('Большее значение показывается раньше.');
        yield AssociationField::new('boardingPoints', 'Точки посадки')->hideOnForm()->setCrudController(BoardingPointCrudController::class);
        yield AssociationField::new('vehicles', 'Суда')->hideOnForm()->setCrudController(VehicleCrudController::class);
        yield AssociationField::new('departures', 'Рейсы')->hideOnForm()->setCrudController(DepartureCrudController::class);
        yield AssociationField::new('scheduleSlots', 'Слоты расписания')->hideOnForm()->setCrudController(ScheduleSlotCrudController::class);
        yield AssociationField::new('users', 'Сотрудники')->onlyOnDetail()->setCrudController(UserCrudController::class);
        yield AssociationField::new('limitRules', 'Правила лимита')->onlyOnDetail()->setCrudController(LimitRuleCrudController::class);
    }

    public function createEntity(string $entityFqcn): Direction
    {
        return new Direction();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof Direction) {
            $entityInstance->refreshName();
        }
        parent::persistEntity($entityManager, $entityInstance);
        if (!$entityInstance instanceof Direction) {
            return;
        }
        foreach ($entityManager->getRepository(TransportType::class)->findBy([], ['id' => 'ASC']) as $transport) {
            $entityManager->persist(new BoardingPoint($entityInstance, $transport, array_fill(0, \count(BoardingPoint::FIELDS), '')));
        }
        $entityManager->flush();
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof Direction) {
            $entityInstance->refreshName();
        }
        parent::updateEntity($entityManager, $entityInstance);
    }
}
