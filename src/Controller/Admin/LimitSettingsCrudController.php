<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Numbers of the settings row. The checks and the saving are the same as in the settings. */
#[IsGranted('ROLE_ADMIN')]
final class LimitSettingsCrudController extends SettingsCrudController
{
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Общие лимиты')
            ->setEntityLabelInPlural('Общие лимиты')
            ->setPageTitle(Crud::PAGE_EDIT, 'Общие лимиты')
            ->setSearchFields(null);
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addFieldset('Билеты на одну почту');
        yield IntegerField::new('ticketsPerDeparture', 'Билетов на рейс');
        yield IntegerField::new('ticketsPerEmail', 'Билетов в день')->setHelp('На один день поездки. Столько же броней можно сделать за день на сайте, отменённые тоже считаются.');
        yield IntegerField::new('maxGroup', 'Группа, чел.')->setHelp('Сколько человек можно записать в один билет.');
        yield FormField::addFieldset('Письма на одну почту');
        yield IntegerField::new('movesPerDay', 'Переносов в сутки');
        yield IntegerField::new('copiesPerDay', 'Копий билета в сутки');
        yield IntegerField::new('codesPerHour', 'Писем с кодом в час')->setHelp('Действует и на вход администратора.');
        yield FormField::addFieldset('Места');
        yield IntegerField::new('dayLimit', 'Всего в сутки')->setHelp('Лимиты направления и вида транспорта меняются в «Справочниках», лимит судна в «Транспортных средствах».');
        yield IntegerField::new('staffQuota', 'Служебная квота')->hideOnIndex();
        yield FormField::addFieldset('Сроки');
        yield IntegerField::new('openDays', 'Открытие за дней')->setHelp('Не более 365 дней.')->hideOnIndex();
        yield IntegerField::new('closeMinutes', 'Закрытие за минут')->hideOnIndex();
        yield IntegerField::new('releaseMinutes', 'Снять резерв за минут')->hideOnIndex();
    }
}
