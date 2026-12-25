<?php

namespace App\Domain;

enum ContactPlace: string
{
    case Header = 'header';
    case Footer = 'footer';
}
