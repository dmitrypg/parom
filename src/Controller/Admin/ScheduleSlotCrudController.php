<?php

namespace App\Controller\Admin;

use App\Entity\Direction;
use App\Entity\ScheduleSlot;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<ScheduleSlot> */
#[IsGranted('ROLE_ADMIN')]
final class ScheduleSlotCrudController extends AbstractCrudController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function getEntityFqcn(): string
    {
        return ScheduleSlot::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Слот расписания')
            ->setEntityLabelInPlural('Слоты расписания')
            ->setDefaultSort(['time' => 'ASC', 'id' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('direction', 'Направление')->setRequired(true);
        yield AssociationField::new('transport', 'Вид транспорта')->hideOnForm();
        yield AssociationField::new('vehicle', 'Судно')->setRequired(true);
        yield TextField::new('time', 'Время')->setRequired(true)->setHelp('ЧЧ:ММ');
        yield IntegerField::new('seatLimit', 'Лимит')->setRequired(true);
    }

    public function createEntity(string $entityFqcn): ScheduleSlot
    {
        $slot = new ScheduleSlot();
        $direction = $this->em->getRepository(Direction::class)->findOneBy([], ['id' => 'ASC']);
        $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy([], ['id' => 'ASC']);
        if ($direction instanceof Direction) {
            $slot->direction = $direction;
        }
        if ($vehicle instanceof Vehicle) {
            $slot->vehicle = $vehicle;
            $slot->transport = $vehicle->transport;
            $slot->seatLimit = $vehicle->capacity;
        }

        return $slot;
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->syncTransport($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->syncTransport($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    private function syncTransport(object $entityInstance): void
    {
        if ($entityInstance instanceof ScheduleSlot && isset($entityInstance->vehicle)) {
            $entityInstance->transport = $entityInstance->vehicle->transport;
        }
    }
}
