<?php

namespace App\Controller\Admin;

use App\Entity\Announcement;
use App\Entity\AuditLog;
use App\Exception\ApiException;
use App\Service\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Announcement> */
#[IsGranted('ROLE_ADMIN')]
final class AnnouncementCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SiteContent $content,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Announcement::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Объявление')
            ->setEntityLabelInPlural('Объявления')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['text']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('enabled', 'Включён'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('text', 'Текст')->setRequired(true)->setMaxLength(500);
        yield DateTimeField::new('startsAt', 'Показывать с')
            ->setRequired(false)
            ->setTimezone('Europe/Moscow')
            ->setHelp('Время московское. Пусто: показывать сразу.');
        yield DateTimeField::new('endsAt', 'Показывать до')
            ->setRequired(false)
            ->setTimezone('Europe/Moscow')
            ->setHelp('Время московское. Пусто: без срока. Конец должен быть позже начала.');
        yield BooleanField::new('enabled', 'Включён');
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAnnouncementChecks(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAnnouncementChecks(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    public function createEntity(string $entityFqcn): Announcement
    {
        return new Announcement();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->prepare($entityInstance, $entityManager, true);
        parent::persistEntity($entityManager, $entityInstance);
        $this->audit($entityManager, 'create', $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->prepare($entityInstance, $entityManager, false);
        parent::updateEntity($entityManager, $entityInstance);
        $this->audit($entityManager, 'update', $entityInstance);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $id = $entityInstance instanceof Announcement ? $entityInstance->id : null;
        parent::deleteEntity($entityManager, $entityInstance);
        $this->audit($entityManager, 'delete', $entityInstance, $id);
    }

    private function withAnnouncementChecks(FormBuilderInterface $builder, bool $creating): FormBuilderInterface
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($creating): void {
            $item = $event->getData();
            if (!$item instanceof Announcement) {
                return;
            }
            try {
                $this->assertSavable($item, $creating);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    private function prepare(object $entityInstance, EntityManagerInterface $entityManager, bool $creating): void
    {
        if (!$entityInstance instanceof Announcement) {
            return;
        }
        $this->assertSavable($entityInstance, $creating, $entityManager);
    }

    private function assertSavable(Announcement $item, bool $creating, ?EntityManagerInterface $entityManager = null): void
    {
        try {
            $this->content->assertAnnouncement($item);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
        $count = ($entityManager ?? $this->em)->getRepository(Announcement::class)->count();
        if ($creating && $count >= SiteContent::MAX_ROWS) {
            throw new UnprocessableEntityHttpException('Не больше '.SiteContent::MAX_ROWS.' записей');
        }
    }

    private function audit(EntityManagerInterface $entityManager, string $operation, object $entityInstance, ?int $id = null): void
    {
        if (!$entityInstance instanceof Announcement) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'site',
            mb_substr((string) ($id ?? $entityInstance->id ?? $entityInstance->text), 0, 200),
            mb_substr((string) json_encode([
                'section' => 'announcements',
                'operation' => $operation,
                'text' => $entityInstance->text,
                'startsAt' => $entityInstance->startsAt?->format(\DATE_ATOM),
                'endsAt' => $entityInstance->endsAt?->format(\DATE_ATOM),
                'enabled' => $entityInstance->enabled,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }
}
