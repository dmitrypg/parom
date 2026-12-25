<?php

namespace App\Domain;

enum CaptchaPurpose: string
{
    case Code = 'code';
    case Password = 'password';
}
