<?php

namespace App\Controller\Admin;

use App\Entity\AuditLog;
use App\Entity\SiteDocument;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<SiteDocument> */
#[IsGranted('ROLE_ADMIN')]
final class SiteDocumentCrudController extends AbstractCrudController
{
    private ?string $uploadedPdf = null;

    public function __construct(private readonly Administration $administration)
    {
    }

    public static function getEntityFqcn(): string
    {
        return SiteDocument::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Документ')
            ->setEntityLabelInPlural('Документы')
            ->setDefaultSort(['position' => 'ASC'])
            ->setSearchFields(['name', 'url']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IntegerField::new('position', 'Позиция')->setDisabled()->hideOnForm();
        yield TextField::new('name', 'Название')->setRequired(true)->setMaxLength(200);
        yield IntegerField::new('version', 'Версия')->setDisabled()->hideOnForm();
        yield TextField::new('url', 'Адрес')->setDisabled()->hideOnForm();
        yield Field::new('pdf', 'PDF')
            ->setFormType(FileType::class)
            ->setFormTypeOptions([
                'mapped' => false,
                'required' => false,
                'attr' => ['accept' => 'application/pdf'],
            ])
            ->setHelp('PDF до 240 КБ. Пустое поле оставляет текущий файл. После загрузки версия растёт, ссылка на сайте обновляется.')
            ->onlyOnForms();
        yield IntegerField::new('position', 'Позиция')->onlyOnForms()->setDisabled();
        yield IntegerField::new('version', 'Версия')->onlyOnForms()->setDisabled();
        yield TextField::new('url', 'Адрес')->onlyOnForms()->setDisabled();
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $this->uploadedPdf = null;
            $document = $event->getData();
            if (!$document instanceof SiteDocument) {
                return;
            }
            try {
                $this->assertName($document);
                $file = $event->getForm()->get('pdf')->getData();
                if ($file instanceof UploadedFile) {
                    $this->uploadedPdf = $this->readPdf($file);
                }
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof SiteDocument) {
            $this->assertName($entityInstance);
            $entityInstance->name = trim($entityInstance->name);
            if (null !== $this->uploadedPdf) {
                try {
                    $this->administration->storeUploadedPdf($entityInstance, $entityInstance->name, $this->uploadedPdf);
                } catch (ApiException $e) {
                    throw new UnprocessableEntityHttpException($e->getMessage(), $e);
                }
            }
        }
        parent::updateEntity($entityManager, $entityInstance);
        $this->audit($entityManager, $entityInstance);
        $this->uploadedPdf = null;
    }

    private function assertName(SiteDocument $document): void
    {
        $name = trim($document->name);
        if ('' === $name || mb_strlen($name) > 200 || str_contains($name, "\0")) {
            throw new UnprocessableEntityHttpException('Заполните название');
        }
    }

    private function readPdf(UploadedFile $file): string
    {
        if (!$file->isValid()) {
            throw new UnprocessableEntityHttpException('Выберите PDF');
        }
        $content = $file->getContent();
        if (!str_starts_with($content, '%PDF') || \strlen($content) > Administration::MAX_PDF) {
            throw new UnprocessableEntityHttpException('Выберите PDF');
        }

        return $content;
    }

    private function audit(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof SiteDocument) {
            return;
        }
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'doc',
            (string) $entityInstance->position,
            mb_substr((string) json_encode([
                'name' => $entityInstance->name,
                'url' => $entityInstance->url,
                'version' => $entityInstance->version,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }
}
