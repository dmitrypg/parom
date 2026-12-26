<?php

namespace App\Controller\Admin;

use App\Domain\DepartureStatus;
use App\Entity\Departure;
use App\Entity\Direction;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Departure> */
#[IsGranted('ROLE_ADMIN')]
final class DepartureCrudController extends AbstractCrudController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Departure::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Рейс')
            ->setEntityLabelInPlural('Рейсы')
            ->setDefaultSort(['date' => 'DESC', 'time' => 'ASC'])
            ->setSearchFields(['date', 'time']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        $readOnlyKey = Crud::PAGE_EDIT === $pageName;
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('date', 'Дата')->setRequired(true)->setHelp('ГГГГ-ММ-ДД');
        yield TextField::new('time', 'Время')->setRequired(true)->setHelp('ЧЧ:ММ');
        yield AssociationField::new('direction', 'Направление')->setRequired(true)->setDisabled($readOnlyKey);
        yield AssociationField::new('transport', 'Вид транспорта')->setDisabled(true);
        yield AssociationField::new('vehicle', 'Судно')->setRequired(true);
        yield ChoiceField::new('status', 'Статус')
            ->setChoices(self::statusChoices())
            ->setRequired(true)
            ->formatValue(static fn (?DepartureStatus $status) => $status?->label() ?? '');
        yield IntegerField::new('seatLimit', 'Лимит мест')->setRequired(true);
        yield IntegerField::new('capacity', 'Вместимость')->hideOnIndex();
        yield AssociationField::new('tickets', 'Билеты')->onlyOnDetail();
        yield AssociationField::new('holds', 'Резервы')->onlyOnDetail();
        yield AssociationField::new('users', 'Сотрудники')->onlyOnDetail()->setCrudController(UserCrudController::class);
    }

    public function createEntity(string $entityFqcn): Departure
    {
        $direction = $this->em->getRepository(Direction::class)->findOneBy([], ['id' => 'ASC']);
        $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy([], ['id' => 'ASC']);
        if ($direction instanceof Direction && $vehicle instanceof Vehicle) {
            return new Departure($direction, $vehicle, '', '', $vehicle->capacity);
        }

        return new Departure();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->prepare($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->prepare($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    private function prepare(object $entityInstance): void
    {
        if (!$entityInstance instanceof Departure) {
            return;
        }
        if (isset($entityInstance->vehicle)) {
            $entityInstance->assignVehicle($entityInstance->vehicle);
        }
        if ('' !== $entityInstance->date && '' !== $entityInstance->time) {
            $entityInstance->moveTo($entityInstance->date, $entityInstance->time);
        }
    }

    /** @return array<string, DepartureStatus> */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (DepartureStatus::cases() as $status) {
            $choices[$status->label()] = $status;
        }

        return $choices;
    }
}
