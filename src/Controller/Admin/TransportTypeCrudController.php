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
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\File;

/** @extends AbstractCrudController<TransportType> */
#[IsGranted('ROLE_ADMIN')]
final class TransportTypeCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return TransportType::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Вид транспорта')
            ->setEntityLabelInPlural('Виды транспорта')
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', 'Название')->setRequired(true);
        yield TextField::new('slug', 'Slug')->setRequired(true)->setHelp('Название на латинице: строчные буквы, цифры и дефис.');
        yield ImageField::new('icon', 'Иконка')
            ->setBasePath(TransportType::ICON_DIR)
            ->setUploadDir('public/transport_type')
            ->setUploadedFileNamePattern('[slug]-[contenthash].[extension]')
            ->setFileConstraints(new File(
                maxSize: '2M',
                mimeTypes: ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'],
                mimeTypesMessage: 'Загрузите картинку PNG, JPEG, WebP или SVG.',
            ))
            ->setRequired(Crud::PAGE_NEW === $pageName)
            ->isDeletable(false)
            ->setHeight(40);
        yield BooleanField::new('visible', 'Виден');
        yield IntegerField::new('dayLimit', 'Лимит');
        yield AssociationField::new('boardingPoints', 'Точки посадки')->hideOnForm()->setCrudController(BoardingPointCrudController::class);
        yield AssociationField::new('vehicles', 'Суда')->hideOnForm()->setCrudController(VehicleCrudController::class);
        yield AssociationField::new('departures', 'Рейсы')->hideOnForm()->setCrudController(DepartureCrudController::class);
        yield AssociationField::new('scheduleSlots', 'Слоты расписания')->hideOnForm()->setCrudController(ScheduleSlotCrudController::class);
        yield AssociationField::new('users', 'Сотрудники')->onlyOnDetail()->setCrudController(UserCrudController::class);
        yield AssociationField::new('limitRules', 'Правила лимита')->onlyOnDetail()->setCrudController(LimitRuleCrudController::class);
    }

    public function createEntity(string $entityFqcn): TransportType
    {
        return new TransportType();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        parent::persistEntity($entityManager, $entityInstance);
        if (!$entityInstance instanceof TransportType) {
            return;
        }
        foreach ($entityManager->getRepository(Direction::class)->findBy([], ['id' => 'ASC']) as $direction) {
            $entityManager->persist(new BoardingPoint($direction, $entityInstance, array_fill(0, \count(BoardingPoint::FIELDS), '')));
        }
        $entityManager->flush();
    }
}
