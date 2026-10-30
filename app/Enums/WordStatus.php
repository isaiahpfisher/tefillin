<?php

namespace App\Enums;

enum WordStatus: string
{
    case Correct = 'correct';
    case Missing = 'missing';
    case Substituted = 'substituted';
    case Inserted = 'inserted';
    case Hinted = 'hinted';
}
