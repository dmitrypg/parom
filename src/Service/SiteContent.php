<?php

namespace App\Service;

use App\Api\Payload;
use App\Domain\Actor;
use App\Domain\BlockPlace;
use App\Domain\ContactPlace;
use App\Domain\ContactType;
use App\Domain\Right;
use App\Domain\StepIcon;
use App\Entity\Announcement;
use App\Entity\Contact;
use App\Entity\ContentBlock;
use App\Entity\FaqItem;
use App\Entity\TripStep;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;

/** Texts of the site. */
final readonly class SiteContent
{
    public const int MAX_ROWS = 50;

    public function __construct(
        private EntityManagerInterface $em,
        private SettingsProvider $settings,
    ) {
    }

    /** @return list<Contact> */
    public function contacts(?ContactPlace $place = null): array
    {
        return array_values(array_filter(
            $this->em->getRepository(Contact::class)->findBy(['enabled' => true], ['position' => 'ASC', 'id' => 'ASC']),
            static fn (Contact $c) => null === $place || \in_array($place->value, $c->places, true),
        ));
    }

    public function firstPhone(): ?Contact
    {
        return array_find($this->contacts(), static fn (Contact $c) => ContactType::Phone === $c->type);
    }

    /** @return list<TripStep> */
    public function steps(): array
    {
        return $this->em->getRepository(TripStep::class)->findBy(['enabled' => true], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<ContentBlock> */
    public function blocks(): array
    {
        return $this->em->getRepository(ContentBlock::class)->findBy(['enabled' => true]);
    }

    /** @return list<Announcement> */
    public function announcements(): array
    {
        $now = new \DateTimeImmutable();

        return array_values(array_filter(
            $this->em->getRepository(Announcement::class)->findBy(['enabled' => true], ['id' => 'DESC']),
            static fn (Announcement $a) => $a->isShown($now),
        ));
    }

    /** @return list<FaqItem> */
    public function faq(): array
    {
        return $this->em->getRepository(FaqItem::class)->findBy(['enabled' => true], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * All records with the disabled ones, for the editor.
     *
     * @return array<string, mixed>
     */
    public function toEditor(): array
    {
        $settings = $this->settings->get();
        $order = ['position' => 'ASC', 'id' => 'ASC'];
        $at = static fn (?\DateTimeImmutable $at) => $at?->format(\DATE_ATOM);

        return [
            'meta' => ['title' => $settings->siteTitle, 'description' => $settings->siteDescription],
            'mail' => ['intro' => $settings->mailIntro, 'signature' => $settings->mailSignature],
            'contacts' => array_map(static fn (Contact $c) => [
                'id' => $c->id, 'type' => $c->type->value, 'title' => $c->title, 'value' => $c->value, 'hours' => $c->hours,
                'header' => \in_array('header', $c->places, true), 'footer' => \in_array('footer', $c->places, true), 'enabled' => $c->enabled,
            ], $this->em->getRepository(Contact::class)->findBy([], $order)),
            'steps' => array_map(static fn (TripStep $s) => [
                'id' => $s->id, 'text' => $s->text, 'icon' => $s->icon->value, 'enabled' => $s->enabled,
            ], $this->em->getRepository(TripStep::class)->findBy([], $order)),
            'blocks' => array_map(fn (BlockPlace $place) => [
                'place' => $place->value, 'title' => $this->block($place)->title, 'text' => $this->block($place)->text, 'enabled' => $this->block($place)->enabled,
            ], BlockPlace::cases()),
            'announcements' => array_map(static fn (Announcement $a) => [
                'id' => $a->id, 'text' => $a->text, 'startsAt' => $at($a->startsAt), 'endsAt' => $at($a->endsAt), 'enabled' => $a->enabled,
            ], $this->em->getRepository(Announcement::class)->findBy([], ['id' => 'DESC'])),
            'faq' => array_map(static fn (FaqItem $f) => [
                'id' => $f->id, 'question' => $f->question, 'answer' => $f->answer, 'enabled' => $f->enabled,
            ], $this->em->getRepository(FaqItem::class)->findBy([], $order)),
        ];
    }

    /** Saves one section of the editor. A list replaces the saved list, and its order becomes the order on the site. */
    public function save(Actor $actor, Payload $data): void
    {
        ApiException::unless($actor->can(Right::Config));
        $settings = $this->settings->get();
        switch ($data->string('section')) {
            case 'meta':
                $settings->siteTitle = $data->required('title', 200);
                $settings->siteDescription = $data->string('description', 300);
                break;
            case 'mail':
                $settings->mailIntro = $data->string('intro', 1000);
                $settings->mailSignature = $data->string('signature', 1000);
                break;
            case 'contacts':
                $this->replace(Contact::class, $data, $this->fillContact(...));
                break;
            case 'steps':
                $this->replace(TripStep::class, $data, function (TripStep $step, Payload $row): void {
                    $step->text = $row->required('text', 300, 'Заполните текст шага');
                    $step->icon = StepIcon::tryFrom($row->string('icon')) ?? throw new ApiException('Выберите иконку');
                    $this->assertStep($step);
                });
                break;
            case 'blocks':
                foreach ($this->rows($data) as $row) {
                    $block = $this->block(BlockPlace::tryFrom($row->string('place')) ?? throw new ApiException('Место блока не найдено'));
                    $block->title = $row->string('title', 200);
                    $block->text = $row->string('text', 1000);
                    $block->enabled = $row->bool('enabled');
                    $this->assertBlock($block);
                    $this->em->persist($block);
                }
                break;
            case 'announcements':
                $this->replace(Announcement::class, $data, function (Announcement $item, Payload $row): void {
                    $item->text = $row->required('text', 500, 'Заполните текст объявления');
                    $item->startsAt = $this->instant($row->string('startsAt'));
                    $item->endsAt = $this->instant($row->string('endsAt'));
                    $this->assertAnnouncement($item);
                });
                break;
            case 'faq':
                $this->replace(FaqItem::class, $data, function (FaqItem $item, Payload $row): void {
                    $item->question = $row->required('question', 300, 'Заполните вопрос');
                    $item->answer = $row->required('answer', 2000, 'Заполните ответ');
                    $this->assertFaq($item);
                });
                break;
            default:
                throw new ApiException('Раздел не найден');
        }
        $this->em->flush();
    }

    private function fillContact(Contact $contact, Payload $row): void
    {
        $contact->type = ContactType::tryFrom($row->string('type')) ?? throw new ApiException('Выберите вид контакта');
        $contact->title = $row->string('title', 100);
        $contact->value = $row->required('value', 200, 'Заполните контакт');
        $contact->hours = $row->string('hours', 200);
        $contact->places = array_values(array_filter(array_column(ContactPlace::cases(), 'value'), $row->bool(...)));
        $this->assertContact($contact);
    }

    public function assertContact(Contact $contact): void
    {
        ApiException::unless('' !== $contact->value && mb_strlen($contact->value) <= 200, 'Заполните контакт');
        ApiException::unless(mb_strlen($contact->title) <= 100, 'Слишком длинное название');
        ApiException::unless(mb_strlen($contact->hours) <= 200, 'Слишком длинные часы работы');
        $allowed = array_column(ContactPlace::cases(), 'value');
        $contact->places = array_values(array_unique(array_values(array_intersect($contact->places, $allowed))));
        ApiException::unless([] !== $contact->places, 'Выберите, где показывать контакт');
        ApiException::unless(ContactType::Email !== $contact->type || false !== filter_var($contact->value, \FILTER_VALIDATE_EMAIL), 'Проверьте почту');
        ApiException::unless(ContactType::Phone !== $contact->type || preg_match('/^\+?[\d\s()-]{5,}$/D', $contact->value), 'Проверьте телефон');
        ApiException::unless(ContactType::Telegram !== $contact->type || preg_match('#^(https://|@?\w{4,32}$)#D', $contact->value), 'Укажите имя в Telegram или ссылку https://');
    }

    public function assertStep(TripStep $step): void
    {
        ApiException::unless('' !== $step->text && mb_strlen($step->text) <= 300, 'Заполните текст шага');
    }

    public function assertBlock(ContentBlock $block): void
    {
        $block->title = trim($block->title);
        $block->text = trim($block->text);
        ApiException::unless(mb_strlen($block->title) <= 200, 'Слишком длинный заголовок');
        ApiException::unless(mb_strlen($block->text) <= 1000, 'Слишком длинный текст');
    }

    public function assertAnnouncement(Announcement $item): void
    {
        $item->text = trim($item->text);
        ApiException::unless('' !== $item->text && mb_strlen($item->text) <= 500, 'Заполните текст объявления');
        ApiException::unless(!$item->startsAt || !$item->endsAt || $item->startsAt < $item->endsAt, 'Объявление должно закончиться позже, чем начнётся');
    }

    public function assertFaq(FaqItem $item): void
    {
        $item->question = trim($item->question);
        $item->answer = trim($item->answer);
        ApiException::unless('' !== $item->question && mb_strlen($item->question) <= 300, 'Заполните вопрос');
        ApiException::unless('' !== $item->answer && mb_strlen($item->answer) <= 2000, 'Заполните ответ');
    }

    /**
     * @template T of object
     *
     * @param class-string<T>            $class
     * @param callable(T, Payload): void $fill
     */
    private function replace(string $class, Payload $data, callable $fill): void
    {
        $saved = [];
        foreach ($this->em->getRepository($class)->findAll() as $item) {
            $saved[$item->id] = $item;
        }
        foreach ($this->rows($data) as $position => $row) {
            $id = $row->optionalInt('id', 1, \PHP_INT_MAX);
            $item = $saved[$id ?? 0] ?? new $class();
            unset($saved[$id ?? 0]);
            $fill($item, $row);
            $item->enabled = $row->bool('enabled');
            if (property_exists($item, 'position')) {
                $item->position = $position;
            }
            $this->em->persist($item);
        }
        array_map($this->em->remove(...), $saved);
    }

    /** @return list<Payload> */
    private function rows(Payload $data): array
    {
        return $data->children('rows', self::MAX_ROWS, 'Не больше '.self::MAX_ROWS.' записей', 0);
    }

    private function block(BlockPlace $place): ContentBlock
    {
        return $this->em->find(ContentBlock::class, $place) ?? new ContentBlock($place);
    }

    private function instant(string $value): ?\DateTimeImmutable
    {
        if ('' === $value) {
            return null;
        }
        $at = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value) ?: throw new ApiException('Проверьте срок объявления');

        return $at->setTimezone(new \DateTimeZone('UTC'));
    }
}
