<?php

namespace App\Controller\Admin;

use App\Domain\Availability;
use App\Domain\DepartureStatus;
use App\Entity\Departure;
use App\Entity\Direction;
use App\Entity\Vehicle;
use App\Security\EasyAdminScope;
use App\Service\AvailabilityCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Departure> */
#[IsGranted('ROLE_STAFF')]
final class DepartureCrudController extends AbstractCrudController
{
    /** @var array<string, array<int, Availability>> */
    private array $availabilityByDate = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EasyAdminScope $scope,
        private readonly AvailabilityCalculator $availability,
    ) {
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
        $actions->disable(Action::DELETE, Action::BATCH_DELETE);
        if (!$this->scope->seesAll()) {
            $actions->disable(Action::NEW, Action::EDIT);
        }

        return $actions;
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
        yield IntegerField::new('heldSeats', 'Резерв')
            ->hideOnForm()
            ->setValue(0)
            ->formatValue(fn (mixed $value, mixed $departure): int => $this->seats($departure)?->held ?? 0);
        yield IntegerField::new('freeSeats', 'Свободно')
            ->hideOnForm()
            ->setValue(0)
            ->formatValue(fn (mixed $value, mixed $departure): int => $this->seats($departure)?->free ?? 0);
        yield IntegerField::new('capacity', 'Вместимость')->hideOnIndex();
        yield AssociationField::new('tickets', 'Билеты')->onlyOnDetail();
        yield AssociationField::new('holds', 'Резервы')->onlyOnDetail();
        if ($this->scope->seesAll()) {
            yield AssociationField::new('users', 'Сотрудники')->onlyOnDetail()->setCrudController(UserCrudController::class);
        }
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $this->scope->limitDepartures($query, 'entity');

        return $query;
    }

    public function detail(AdminContext $context): KeyValueStore|Response
    {
        $departure = $context->getEntity()->getInstance();
        if (!$departure instanceof Departure || !$this->scope->visibleDeparture($departure)) {
            throw new NotFoundHttpException('Рейс не найден');
        }

        return parent::detail($context);
    }

    public function new(AdminContext $context): KeyValueStore|Response
    {
        $this->denyStaffEdit();

        return parent::new($context);
    }

    public function edit(AdminContext $context): KeyValueStore|Response
    {
        $this->denyStaffEdit();

        return parent::edit($context);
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

    private function seats(mixed $departure): ?Availability
    {
        if (!$departure instanceof Departure || null === $departure->id) {
            return null;
        }
        $this->availabilityByDate[$departure->date] ??= $this->availability->forPeriod($departure->date, $departure->date);

        return $this->availabilityByDate[$departure->date][$departure->id] ?? null;
    }

    private function denyStaffEdit(): void
    {
        if (!$this->scope->seesAll()) {
            throw $this->createAccessDeniedException();
        }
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
