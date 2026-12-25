<?php

namespace App\Rest\Output;

use App\Entity\Settings;
use App\Service\SiteContent;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

final readonly class ContentView
{
    /**
     * @param list<ContactView>        $contacts
     * @param list<StepView>           $steps
     * @param array<string, BlockView> $blocks
     * @param list<AnnouncementView>   $announcements
     * @param list<FaqView>            $faq
     */
    public function __construct(
        public MetaView $meta,
        public array $contacts,
        public array $steps,
        #[OA\Property(description: 'Ключ: hero, booking_note, steps, boarding. Выключенного блока в ответе нет', type: 'object', additionalProperties: new OA\AdditionalProperties(ref: new Model(type: BlockView::class)))]
        public array|\stdClass $blocks,
        public array $announcements,
        public array $faq,
    ) {
    }

    public static function from(Settings $settings, SiteContent $content): self
    {
        $blocks = [];
        foreach ($content->blocks() as $block) {
            $blocks[$block->place->value] = BlockView::from($block);
        }

        return new self(
            new MetaView($settings->siteTitle, $settings->siteDescription),
            array_map(ContactView::from(...), $content->contacts()),
            array_map(StepView::from(...), $content->steps()),
            // An empty PHP array would become a JSON list.
            $blocks ?: new \stdClass(),
            array_map(AnnouncementView::from(...), $content->announcements()),
            array_map(FaqView::from(...), $content->faq()),
        );
    }
}
