<?php

namespace App\Controller\Admin;

use App\Domain\Moscow;
use App\Entity\LimitRule;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** @extends AbstractCrudController<LimitRule> */
#[IsGranted('ROLE_ADMIN')]
final class LimitRuleCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return LimitRule::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Правило лимита')
            ->setEntityLabelInPlural('Правила лимита')
            ->setDefaultSort(['dateFrom' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('id', 'Номер')->hideOnForm();
        yield TextField::new('dateFrom', 'Начало')->setRequired(true)->setHelp('ГГГГ-ММ-ДД');
        yield TextField::new('dateTo', 'Конец')->setRequired(true)->setHelp('ГГГГ-ММ-ДД');
        yield AssociationField::new('direction', 'Направление')
            ->setRequired(false)
            ->setHelp('Пустое значение: все направления.');
        yield AssociationField::new('transport', 'Вид транспорта')
            ->setRequired(false)
            ->setHelp('Пустое значение: все виды.');
        yield IntegerField::new('seatLimit', 'Лимит')->setRequired(true);
    }

    public function createEntity(string $entityFqcn): LimitRule
    {
        $rule = new LimitRule();
        $rule->id = Uuid::v7()->toRfc4122();
        $rule->dateFrom = Moscow::today();
        $rule->dateTo = Moscow::today();

        return $rule;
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

    private function prepare(object $entityInstance): void
    {
        if (!$entityInstance instanceof LimitRule) {
            return;
        }
        if ('' === $entityInstance->id) {
            $entityInstance->id = Uuid::v7()->toRfc4122();
        }
        if ($entityInstance->dateFrom > $entityInstance->dateTo) {
            throw new UnprocessableEntityHttpException('Проверьте период');
        }
    }
}
