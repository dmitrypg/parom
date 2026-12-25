<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class CaptchaView
{
    public function __construct(
        public string $id,
        #[OA\Property(description: 'Картинка PNG в формате data URL')]
        public string $image,
        #[OA\Property(description: 'Ключ виджета Yandex SmartCaptcha. null: показываем картинку')]
        public ?string $clientKey,
    ) {
    }
}
