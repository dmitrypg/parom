<?php

namespace App\Controller\Admin;

use App\Domain\StepIcon;
use App\Entity\AuditLog;
use App\Entity\TripStep;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<TripStep> */
#[IsGranted('ROLE_ADMIN')]
final class TripStepCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SiteContent $content,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return TripStep::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Шаг поездки')
            ->setEntityLabelInPlural('Шаги поездки')
            ->setDefaultSort(['position' => 'ASC', 'id' => 'ASC'])
            ->setSearchFields(['text']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('enabled', 'Включён'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('text', 'Текст')->setRequired(true)->setMaxLength(300);
        yield ChoiceField::new('icon', 'Иконка')
            ->setChoices(self::iconChoices())
            ->setRequired(true)
            ->formatValue(static fn (?StepIcon $icon) => $icon?->label() ?? '');
        yield IntegerField::new('position', 'Порядок');
        yield BooleanField::new('enabled', 'Включён');
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withStepChecks(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withStepChecks(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    public function createEntity(string $entityFqcn): TripStep
    {
        $step = new TripStep();
        $step->position = $this->nextPosition();

        return $step;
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
        $id = $entityInstance instanceof TripStep ? $entityInstance->id : null;
        parent::deleteEntity($entityManager, $entityInstance);
        $this->audit($entityManager, 'delete', $entityInstance, $id);
    }

    private function withStepChecks(FormBuilderInterface $builder, bool $creating): FormBuilderInterface
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($creating): void {
            $step = $event->getData();
            if (!$step instanceof TripStep) {
                return;
            }
            try {
                $this->assertSavable($step, $creating);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    private function prepare(object $entityInstance, EntityManagerInterface $entityManager, bool $creating): void
    {
        if (!$entityInstance instanceof TripStep) {
            return;
        }
        $this->assertSavable($entityInstance, $creating, $entityManager);
    }

    private function assertSavable(TripStep $step, bool $creating, ?EntityManagerInterface $entityManager = null): void
    {
        try {
            $this->content->assertStep($step);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
        $count = ($entityManager ?? $this->em)->getRepository(TripStep::class)->count();
        if ($creating && $count >= SiteContent::MAX_ROWS) {
            throw new UnprocessableEntityHttpException('Не больше '.SiteContent::MAX_ROWS.' записей');
        }
    }

    private function nextPosition(): int
    {
        $max = $this->em->createQuery('SELECT MAX(s.position) FROM App\Entity\TripStep s')->getSingleScalarResult();

        return null === $max ? 0 : ((int) $max) + 1;
    }

    private function audit(EntityManagerInterface $entityManager, string $operation, object $entityInstance, ?int $id = null): void
    {
        if (!$entityInstance instanceof TripStep) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'site',
            mb_substr((string) ($id ?? $entityInstance->id ?? $entityInstance->text), 0, 200),
            mb_substr((string) json_encode([
                'section' => 'steps',
                'operation' => $operation,
                'text' => $entityInstance->text,
                'icon' => $entityInstance->icon->value,
                'enabled' => $entityInstance->enabled,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }

    /** @return array<string, StepIcon> */
    private static function iconChoices(): array
    {
        $choices = [];
        foreach (StepIcon::cases() as $icon) {
            $choices[$icon->label()] = $icon;
        }

        return $choices;
    }
}
