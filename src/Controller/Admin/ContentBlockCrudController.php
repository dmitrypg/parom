<?php

namespace App\Controller\Admin;

use App\Domain\BlockPlace;
use App\Entity\AuditLog;
use App\Entity\ContentBlock;
use App\Exception\ApiException;
use App\Service\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<ContentBlock> */
#[IsGranted('ROLE_ADMIN')]
final class ContentBlockCrudController extends AbstractCrudController
{
    public function __construct(private readonly SiteContent $content)
    {
    }

    public static function getEntityFqcn(): string
    {
        return ContentBlock::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Контентный блок')
            ->setEntityLabelInPlural('Контентные блоки')
            ->setDefaultSort(['place' => 'ASC'])
            ->setSearchFields(['title', 'text']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('place', 'Место')->setChoices(self::placeChoices()))
            ->add(BooleanFilter::new('enabled', 'Включён'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield ChoiceField::new('place', 'Место')
            ->setChoices(self::placeChoices())
            ->setFormTypeOption('disabled', true)
            ->formatValue(static fn (?string $place) => BlockPlace::tryFrom((string) $place)?->label() ?? '');
        yield TextField::new('title', 'Заголовок')->setRequired(false)->setMaxLength(200);
        yield TextareaField::new('text', 'Текст')->setRequired(false)->setMaxLength(1000)->hideOnIndex();
        yield BooleanField::new('enabled', 'Включён');
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $block = $event->getData();
            if (!$block instanceof ContentBlock) {
                return;
            }
            try {
                $this->assertSavable($block);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof ContentBlock) {
            $this->assertSavable($entityInstance);
        }
        parent::updateEntity($entityManager, $entityInstance);
        $this->audit($entityManager, $entityInstance);
    }

    private function assertSavable(ContentBlock $block): void
    {
        try {
            $this->content->assertBlock($block);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function audit(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof ContentBlock) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'site',
            $entityInstance->getPlace(),
            mb_substr((string) json_encode([
                'section' => 'blocks',
                'operation' => 'update',
                'place' => $entityInstance->getPlace(),
                'title' => $entityInstance->title,
                'text' => $entityInstance->text,
                'enabled' => $entityInstance->enabled,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }

    /** @return array<string, string> */
    private static function placeChoices(): array
    {
        $choices = [];
        foreach (BlockPlace::cases() as $place) {
            $choices[$place->label()] = $place->value;
        }

        return $choices;
    }
}
