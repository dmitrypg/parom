<?php

namespace App\Controller\Admin;

use App\Entity\AuditLog;
use App\Entity\Settings;
use App\Exception\ApiException;
use App\Service\Administration;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Settings> */
#[IsGranted('ROLE_ADMIN')]
final class SettingsCrudController extends AbstractCrudController
{
    public function __construct(private readonly Administration $administration)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Settings::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Настройка')
            ->setEntityLabelInPlural('Настройки')
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['siteTitle', 'ticketTitle']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IntegerField::new('id')->hideOnForm();
        yield FormField::addFieldset('Сайт');
        yield TextField::new('siteTitle', 'Название сайта')->setRequired(true)->setMaxLength(200);
        yield TextareaField::new('siteDescription', 'Описание сайта')->setRequired(false)->setMaxLength(300)->hideOnIndex();
        yield FormField::addFieldset('Письма');
        yield TextareaField::new('mailIntro', 'Вступление')->setRequired(false)->setMaxLength(1000)->hideOnIndex();
        yield TextareaField::new('mailSignature', 'Подпись')->setRequired(false)->setMaxLength(1000)->hideOnIndex();
        yield FormField::addFieldset('Билет');
        yield TextField::new('ticketTitle', 'Заголовок билета')->setRequired(true)->setMaxLength(100);
        yield ArrayField::new('sources', 'Источники')->setHelp('От 1 до 50 значений, каждое до 60 символов.')->hideOnIndex();
        yield FormField::addFieldset('Лимиты');
        yield IntegerField::new('dayLimit', 'Всего в сутки');
        yield IntegerField::new('maxGroup', 'Группа, чел.');
        yield IntegerField::new('ticketsPerDeparture', 'Билетов на почту на рейс')->hideOnIndex();
        yield IntegerField::new('ticketsPerEmail', 'Билетов на почту в день')->hideOnIndex();
        yield IntegerField::new('staffQuota', 'Служебная квота')->hideOnIndex();
        yield IntegerField::new('openDays', 'Открытие за дней')->setHelp('Не более 365 дней.')->hideOnIndex();
        yield IntegerField::new('closeMinutes', 'Закрытие за минут')->hideOnIndex();
        yield IntegerField::new('releaseMinutes', 'Снять резерв за минут')->hideOnIndex();
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.id = :settingsId')
            ->setParameter('settingsId', Settings::ID);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $settings = $event->getData();
            if (!$settings instanceof Settings) {
                return;
            }
            try {
                $this->assertSavable($settings, false);
            } catch (UnprocessableEntityHttpException $e) {
                $event->getForm()->addError(new FormError($e->getMessage()));
            }
        });

        return $builder;
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof Settings) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }
        $connection = $entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $this->assertSavable($entityInstance, true);
            $this->administration->refreshOpenHolds($entityInstance);
            parent::updateEntity($entityManager, $entityInstance);
            $this->administration->assertUpcomingLoadFits();
            $this->audit($entityManager, $entityInstance);
            $connection->commit();
        } catch (ApiException|UnprocessableEntityHttpException $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e instanceof UnprocessableEntityHttpException ? $e : new UnprocessableEntityHttpException($e->getMessage(), $e);
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }

    private function assertSavable(Settings $settings, bool $flushLoad): void
    {
        try {
            $this->administration->assertSettings($settings);
            $this->administration->assertUpcomingLoadFits($flushLoad);
        } catch (ApiException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function audit(EntityManagerInterface $entityManager, Settings $settings): void
    {
        $user = $this->getUser();
        $entityManager->persist(new AuditLog(
            $user?->getUserIdentifier() ?: 'Гость',
            'settings',
            (string) $settings->id,
            mb_substr((string) json_encode([
                'siteTitle' => $settings->siteTitle,
                'ticketTitle' => $settings->ticketTitle,
                'dayLimit' => $settings->dayLimit,
                'maxGroup' => $settings->maxGroup,
                'ticketsPerDeparture' => $settings->ticketsPerDeparture,
                'ticketsPerEmail' => $settings->ticketsPerEmail,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 0, 500),
        ));
        $entityManager->flush();
    }
}
