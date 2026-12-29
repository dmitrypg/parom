<?php

namespace App\Command;

use App\Domain\Network;
use App\Domain\NotificationKind;
use App\Domain\StepIcon;
use App\Entity\BoardingPoint;
use App\Entity\Contact;
use App\Entity\ContentBlock;
use App\Entity\Direction;
use App\Entity\NotificationTemplate;
use App\Entity\ScheduleSlot;
use App\Entity\Settings;
use App\Entity\SiteDocument;
use App\Entity\TransportType;
use App\Entity\TripStep;
use App\Entity\Vehicle;
use App\Service\ScheduleFiller;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:install', 'Создаёт настройки, транспорт, точки посадки и базовое расписание')]
final readonly class InstallCommand
{
    // Data of the prototype. The carrier must replace it before launch.
    private const array VEHICLES = [['Маяк', 60], ['Берег', 120], ['Бриз', 24]];
    /** By transport type: seats on sale, then the departure times of each direction. */
    private const array SLOTS = [
        [60, ['08:00', '10:00', '12:00', '14:00', '16:00', '18:00'], ['09:00', '11:00', '13:00', '15:00', '17:00', '19:00']],
        [100, ['07:30', '11:30', '15:30', '19:30'], ['09:00', '13:00', '17:00', '21:00']],
        [20, ['08:30', '10:30', '12:30', '14:30', '16:30', '18:30'], ['09:30', '11:30', '13:30', '15:30', '17:30', '19:30']],
    ];

    private const array STEPS = [
        ['Выберите рейс и укажите количество пассажиров.', StepIcon::Calendar],
        ['Сохраните билет с QR-кодом на устройстве.', StepIcon::Ticket],
        ['Приходите к месту посадки за 20 минут.', StepIcon::Clock],
        ['Покажите QR-код контролёру при посадке.', StepIcon::Scan],
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private ScheduleFiller $filler,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->em->find(Settings::class, Settings::ID)) {
            $io->note('Настройки уже созданы, они не изменены.');
        } else {
            $this->em->persist(new Settings());
            $this->addContent();
            $this->em->persist(new SiteDocument(0, 'Условия использования сайта', '/terms.pdf'));
            $this->em->persist(new SiteDocument(1, 'Политика обработки персональных данных', '/privacy.pdf'));
            foreach (NotificationKind::cases() as $kind) {
                $this->em->persist(new NotificationTemplate($kind));
            }
            $directions = [];
            foreach (Network::DIRECTIONS as $i => $row) {
                $id = Direction::idOf($i);
                $direction = $this->em->find(Direction::class, $id);
                if (!$direction) {
                    $direction = new Direction($id, ...$row);
                    $this->em->persist($direction);
                }
                $directions[] = $direction;
            }
            $transports = [];
            foreach (Network::TRANSPORTS as $i => $row) {
                $id = TransportType::idOf($i);
                $transport = $this->em->find(TransportType::class, $id);
                if (!$transport) {
                    $transport = new TransportType($id, ...$row);
                    $this->em->persist($transport);
                }
                $transports[] = $transport;
            }
            foreach ($directions as $direction) {
                foreach ($transports as $transport) {
                    $this->addPoint($direction, $transport);
                    $this->addVehicle($direction, $transport);
                }
            }
            $this->em->flush();
        }
        $io->success('Готово. Новых рейсов: '.$this->filler->fill());

        return Command::SUCCESS;
    }

    private function addContent(): void
    {
        $contact = new Contact();
        $contact->title = 'Справочная';
        $contact->value = '+7 (800) 222-50-81';
        $contact->hours = 'Ежедневно с 08:00 до 20:00';
        $this->em->persist($contact);
        foreach (self::STEPS as $i => [$text, $icon]) {
            $step = new TripStep();
            $step->text = $text;
            $step->icon = $icon;
            $step->position = $i;
            $this->em->persist($step);
        }
        array_map($this->em->persist(...), ContentBlock::defaults());
    }

    private function addPoint(Direction $direction, TransportType $transport): void
    {
        $i = $direction->index() * 3 + $transport->index();
        $this->em->persist(new BoardingPoint($direction, $transport, [
            ['Морской вокзал', 'Станция «Береговая»', 'Малый причал'][$transport->index()].', '.$direction->from,
            ['ул. Морская', 'ул. Вокзальная', 'наб. Южная'][$transport->index()].', '.($i + 1),
            'От остановки «Центр» на автобусе № '.(12 + $i).' до конечной. Следуйте к синему указателю у входа № '.($i + 1).'.',
            'ул. Портовая, '.($i + 2),
            'Круглосуточно, первый час бесплатно.',
            (150 + $i * 50).' м',
            'Въезд справа от шлагбаума. Идите по размеченной дорожке к терминалу.',
            '',
            '',
        ]));
    }

    private function addVehicle(Direction $direction, TransportType $transport): void
    {
        [$name, $capacity] = self::VEHICLES[$transport->index()];
        $vehicle = new Vehicle();
        $vehicle->code = 'V'.$transport->index().$direction->index();
        $vehicle->name = $name.' '.$direction->id;
        $vehicle->transport = $transport;
        $vehicle->capacity = $capacity;
        $vehicle->directions->add($direction);
        $this->em->persist($vehicle);
        $slots = self::SLOTS[$transport->index()];
        foreach ($slots[$direction->id] as $time) {
            $slot = new ScheduleSlot();
            $slot->direction = $direction;
            $slot->transport = $transport;
            $slot->time = $time;
            $slot->vehicle = $vehicle;
            $slot->seatLimit = $slots[0];
            $this->em->persist($slot);
        }
    }
}
