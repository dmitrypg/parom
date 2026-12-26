<?php

namespace App\Controller\Admin;

use App\Entity\TransportType;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** @extends AbstractCrudController<Vehicle> */
#[IsGranted('ROLE_ADMIN')]
final class VehicleCrudController extends AbstractCrudController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Vehicle::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Судно')
            ->setEntityLabelInPlural('Суда')
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['code', 'name']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('code', 'Код')->setRequired(true);
        yield TextField::new('name', 'Название')->setRequired(true);
        yield AssociationField::new('transport', 'Вид транспорта')->setRequired(true);
        yield IntegerField::new('capacity', 'Вместимость')->setRequired(true);
        yield AssociationField::new('directions', 'Направления')->setRequired(true);
        yield IntegerField::new('durationMinutes', 'Длительность')->setHelp('Минуты в пути.');
        yield IntegerField::new('prepMinutes', 'Подготовка')->setHelp('Минуты до следующего рейса.');
        yield IntegerField::new('dayLimit', 'Лимит');
        yield BooleanField::new('paused', 'Пауза');
        yield AssociationField::new('departures', 'Рейсы')->onlyOnDetail()->setCrudController(DepartureCrudController::class);
        yield AssociationField::new('scheduleSlots', 'Слоты расписания')->onlyOnDetail()->setCrudController(ScheduleSlotCrudController::class);
        yield AssociationField::new('scheduleTemplates', 'Шаблоны расписания')->onlyOnDetail()->setCrudController(ScheduleTemplateCrudController::class);
    }

    public function createEntity(string $entityFqcn): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->code = Uuid::v7()->toRfc4122();
        $transport = $this->em->getRepository(TransportType::class)->findOneBy([], ['id' => 'ASC']);
        if ($transport instanceof TransportType) {
            $vehicle->transport = $transport;
        }

        return $vehicle;
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof Vehicle && '' === $entityInstance->code) {
            $entityInstance->code = Uuid::v7()->toRfc4122();
        }
        parent::persistEntity($entityManager, $entityInstance);
    }
}
