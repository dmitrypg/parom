<?php

namespace App\Controller\Admin;

use App\Domain\ContactPlace;
use App\Domain\ContactType;
use App\Entity\AuditLog;
use App\Entity\Contact;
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

/** @extends AbstractCrudController<Contact> */
#[IsGranted('ROLE_ADMIN')]
final class ContactCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SiteContent $content,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Contact::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Контакт')
            ->setEntityLabelInPlural('Контакты')
            ->setDefaultSort(['position' => 'ASC', 'id' => 'ASC'])
            ->setSearchFields(['title', 'value', 'hours']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('enabled', 'Включён'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield ChoiceField::new('type', 'Вид')
            ->setChoices(self::typeChoices())
            ->setRequired(true)
            ->formatValue(static fn (?ContactType $type) => $type?->label() ?? '');
        yield TextField::new('title', 'Название')->setRequired(false)->setMaxLength(100);
        yield TextField::new('value', 'Номер, адрес или ссылка')->setRequired(true)->setMaxLength(200);
        yield TextField::new('hours', 'Часы работы')->setRequired(false)->setMaxLength(200)->hideOnIndex();
        yield ChoiceField::new('places', 'Где показывать')
            ->setChoices(self::placeChoices())
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setRequired(true)
            ->formatValue(static function (?array $places): string {
                $labels = [];
                foreach ($places ?? [] as $place) {
                    $labels[] = ContactPlace::tryFrom((string) $place)?->label() ?? (string) $place;
                }

                return implode(', ', $labels);
            });
        yield IntegerField::new('position', 'Порядок');
        yield BooleanField::new('enabled', 'Включён');
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withContactChecks(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withContactChecks(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    public function createEntity(string $entityFqcn): Contact
    {
        $contact = new Contact();
        $contact->position = $this->nextPosition();

        return $contact;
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
        $id = $entityInstance instanceof Contact ? $entityInstance->id : null;
        parent::deleteEntity($entityManager, $entityInstance);
        $this->audit($entityManager, 'delete', $entityInstance, $id);
    }

    private function withContactChecks(FormBuilderInterface $builder, bool $creating): FormBuilderInterface
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($creating): void {
            $contact = $event->getData();
            if (!$contact instanceof Contact) {
                return;
            }
            try {
                $this->assertSavable($contact, $creating);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    private function prepare(object $entityInstance, EntityManagerInterface $entityManager, bool $creating): void
    {
        if (!$entityInstance instanceof Contact) {
            return;
        }
        $this->assertSavable($entityInstance, $creating, $entityManager);
    }

    private function assertSavable(Contact $contact, bool $creating, ?EntityManagerInterface $entityManager = null): void
    {
        try {
            $this->content->assertContact($contact);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
        $count = ($entityManager ?? $this->em)->getRepository(Contact::class)->count();
        if ($creating && $count >= SiteContent::MAX_ROWS) {
            throw new UnprocessableEntityHttpException('Не больше '.SiteContent::MAX_ROWS.' записей');
        }
    }

    private function nextPosition(): int
    {
        $max = $this->em->createQuery('SELECT MAX(c.position) FROM App\Entity\Contact c')->getSingleScalarResult();

        return null === $max ? 0 : ((int) $max) + 1;
    }

    private function audit(EntityManagerInterface $entityManager, string $operation, object $entityInstance, ?int $id = null): void
    {
        if (!$entityInstance instanceof Contact) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'site',
            mb_substr((string) ($id ?? $entityInstance->id ?? $entityInstance->value), 0, 200),
            mb_substr((string) json_encode([
                'section' => 'contacts',
                'operation' => $operation,
                'type' => $entityInstance->type->value,
                'title' => $entityInstance->title,
                'value' => $entityInstance->value,
                'places' => $entityInstance->places,
                'enabled' => $entityInstance->enabled,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }

    /** @return array<string, ContactType> */
    private static function typeChoices(): array
    {
        $choices = [];
        foreach (ContactType::cases() as $type) {
            $choices[$type->label()] = $type;
        }

        return $choices;
    }

    /** @return array<string, string> */
    private static function placeChoices(): array
    {
        $choices = [];
        foreach (ContactPlace::cases() as $place) {
            $choices[$place->label()] = $place->value;
        }

        return $choices;
    }
}
