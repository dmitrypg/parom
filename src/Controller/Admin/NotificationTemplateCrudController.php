<?php

namespace App\Controller\Admin;

use App\Domain\NotificationKind;
use App\Entity\AuditLog;
use App\Entity\NotificationTemplate;
use App\Exception\ApiException;
use App\Service\Administration;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<NotificationTemplate> */
#[IsGranted('ROLE_ADMIN')]
final class NotificationTemplateCrudController extends AbstractCrudController
{
    public function __construct(private readonly Administration $administration)
    {
    }

    public static function getEntityFqcn(): string
    {
        return NotificationTemplate::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Тема уведомления')
            ->setEntityLabelInPlural('Темы уведомлений')
            ->setDefaultSort(['kind' => 'ASC'])
            ->setSearchFields(['subject']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield ChoiceField::new('kind', 'Вид письма')
            ->setChoices(self::kindChoices())
            ->setFormTypeOption('disabled', true)
            ->formatValue(static fn (?string $kind) => NotificationKind::tryFrom((string) $kind)?->label() ?? '');
        yield TextField::new('subject', 'Тема')->setRequired(true)->setMaxLength(200);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $template = $event->getData();
            if (!$template instanceof NotificationTemplate) {
                return;
            }
            try {
                $this->assertSavable($template);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof NotificationTemplate) {
            $this->assertSavable($entityInstance);
        }
        parent::updateEntity($entityManager, $entityInstance);
        $this->audit($entityManager, $entityInstance);
    }

    private function assertSavable(NotificationTemplate $template): void
    {
        try {
            $this->administration->assertTemplate($template);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function audit(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof NotificationTemplate) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'messages',
            $entityInstance->getKind(),
            mb_substr((string) json_encode([
                'kind' => $entityInstance->getKind(),
                'subject' => $entityInstance->subject,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }

    /** @return array<string, string> */
    private static function kindChoices(): array
    {
        $choices = [];
        foreach (NotificationKind::cases() as $kind) {
            $choices[$kind->label()] = $kind->value;
        }

        return $choices;
    }
}
