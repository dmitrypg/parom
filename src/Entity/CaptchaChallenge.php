<?php

namespace App\Entity;

use App\Domain\CaptchaPurpose;
use App\Domain\Portal;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'captcha_challenge')]
class CaptchaChallenge
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $id;

    #[ORM\Column(length: 20)]
    public Portal $portal;

    #[ORM\Column(length: 20)]
    public CaptchaPurpose $purpose;

    #[ORM\Column(length: 10)]
    public string $answer;

    #[ORM\Column]
    public \DateTimeImmutable $expiresAt;
}
