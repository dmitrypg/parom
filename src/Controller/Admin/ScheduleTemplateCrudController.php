<?php

namespace App\Controller\Admin;

use App\Entity\ScheduleTemplate;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** @extends AbstractCrudController<ScheduleTemplate> */
#[IsGranted('ROLE_ADMIN')]
final class ScheduleTemplateCrudController extends AbstractCrudController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function getEntityFqcn(): string
    {
        return ScheduleTemplate::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Шаблон расписания')
            ->setEntityLabelInPlural('Шаблоны расписания')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('id', 'Номер')->hideOnForm();
        yield TextField::new('name', 'Название')->setRequired(true);
        yield AssociationField::new('vehicle', 'Судно')->setRequired(true);
        yield ChoiceField::new('weekdays', 'Дни')
            ->setChoices([
                'Воскресенье' => 0,
                'Понедельник' => 1,
                'Вторник' => 2,
                'Среда' => 3,
                'Четверг' => 4,
                'Пятница' => 5,
                'Суббота' => 6,
            ])
            ->allowMultipleChoices()
            ->setRequired(true);
        yield ArrayField::new('times', 'Время')->setHelp('Московское время, например 09:00.');
        yield IntegerField::new('capacity', 'Вместимость')->setRequired(true);
        yield IntegerField::new('seatLimit', 'Лимит мест')->setRequired(true);
        yield IntegerField::new('staffQuota', 'Квота сотрудника');
        yield IntegerField::new('closeMinutes', 'Закрытие бронирования')->setHelp('Минуты до отправления.');
        yield IntegerField::new('releaseMinutes', 'Снятие резерва')->setHelp('Минуты до отправления.');
    }

    public function createEntity(string $entityFqcn): ScheduleTemplate
    {
        $template = new ScheduleTemplate();
        $template->id = Uuid::v7()->toRfc4122();
        $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy([], ['id' => 'ASC']);
        if ($vehicle instanceof Vehicle) {
            $template->vehicle = $vehicle;
            $template->capacity = $vehicle->capacity;
            $template->seatLimit = $vehicle->capacity;
        }

        return $template;
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof ScheduleTemplate && '' === $entityInstance->id) {
            $entityInstance->id = Uuid::v7()->toRfc4122();
        }
        parent::persistEntity($entityManager, $entityInstance);
    }
}
