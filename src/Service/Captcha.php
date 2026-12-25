<?php

namespace App\Service;

use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use App\Exception\ApiException;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Yandex SmartCaptcha when its keys are set. Without the keys, a picture with four digits,
 * which stops simple scripts but not a targeted attack.
 */
final readonly class Captcha
{
    private const string TTL = '+5 minutes';
    private const string VALIDATE = 'https://smartcaptcha.cloud.yandex.ru/validate';

    public function __construct(
        private Connection $connection,
        private HttpClientInterface $http,
        private RequestStack $requests,
        private LoggerInterface $logger,
        #[Autowire('%env(SMARTCAPTCHA_CLIENT_KEY)%')]
        private string $clientKey,
        #[Autowire('%env(SMARTCAPTCHA_SERVER_KEY)%')]
        private string $serverKey,
    ) {
    }

    /** @return string|null public key for the widget, null when the picture is used */
    public function clientKey(): ?string
    {
        return '' !== $this->clientKey && '' !== $this->serverKey ? $this->clientKey : null;
    }

    /** @return array{id: string, src: string, key: string|null} */
    public function create(Portal $portal, CaptchaPurpose $purpose): array
    {
        $id = Uuid::v4()->toRfc4122();
        if (null !== $key = $this->clientKey()) {
            return ['id' => $id, 'src' => '', 'key' => $key];
        }
        $answer = (string) random_int(1000, 9999);
        $this->connection->insert('captcha_challenge', [
            'id' => $id,
            'portal' => $portal->value,
            'purpose' => $purpose->value,
            'answer' => $answer,
            'expires_at' => gmdate('Y-m-d H:i:s', strtotime(self::TTL)),
        ]);

        return ['id' => $id, 'src' => 'data:image/png;base64,'.base64_encode($this->draw($answer)), 'key' => null];
    }

    /**
     * Each challenge gives one attempt, right or wrong.
     *
     * @param string $answer digits from the picture or the token of SmartCaptcha
     */
    public function verify(string $id, string $answer, Portal $portal, CaptchaPurpose $purpose): void
    {
        if (null !== $this->clientKey()) {
            ApiException::unless($this->isHuman($answer), 'Проверка не пройдена. Повторите её.');

            return;
        }
        $matched = $this->connection->executeStatement(
            'DELETE FROM captcha_challenge WHERE id = ? AND answer = ? AND portal = ? AND purpose = ? AND expires_at > ?',
            [$id, $answer, $portal->value, $purpose->value, gmdate('Y-m-d H:i:s')],
        );
        if (1 !== $matched) {
            $this->connection->executeStatement(
                'DELETE FROM captcha_challenge WHERE id = ? AND portal = ? AND purpose = ?',
                [$id, $portal->value, $purpose->value],
            );
            throw new ApiException('Проверьте код с картинки');
        }
    }

    /** https://yandex.cloud/docs/smartcaptcha/concepts/validation */
    private function isHuman(string $token): bool
    {
        try {
            $response = $this->http->request('POST', self::VALIDATE, ['timeout' => 5, 'body' => [
                'secret' => $this->serverKey, 'token' => $token, 'ip' => $this->requests->getCurrentRequest()?->getClientIp(),
            ]]);

            return 'ok' === ($response->toArray()['status'] ?? null);
        } catch (ExceptionInterface $e) {
            $this->logger->error('SmartCaptcha failed: {message}', ['message' => $e->getMessage()]);

            return false;
        }
    }

    private function draw(string $answer): string
    {
        [$width, $height] = [250, 88];
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $noise = imagecolorallocate($image, 255, 107, 0);
        foreach (str_split($answer) as $i => $digit) {
            $glyph = imagecreatetruecolor(9, 15);
            imagefill($glyph, 0, 0, imagecolorallocate($glyph, 255, 255, 255));
            imagestring($glyph, 5, 0, 0, $digit, imagecolorallocate($glyph, 16, 42, 67));
            $glyph = imagescale($glyph, 36, 60, \IMG_BILINEAR_FIXED);
            $glyph = imagerotate($glyph, random_int(-18, 18), imagecolorallocate($glyph, 255, 255, 255));
            imagecolortransparent($glyph, imagecolorallocate($glyph, 255, 255, 255));
            imagecopymerge($image, $glyph, 14 + $i * 57 + random_int(-5, 5), random_int(2, 14), 0, 0, imagesx($glyph), imagesy($glyph), 100);
        }
        imagesetthickness($image, 2);
        for ($i = 0; $i < 4; ++$i) {
            imageline($image, 0, random_int(0, $height), $width, random_int(0, $height), $noise);
        }
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
