<?php

namespace App\Enums;

trait ListsTrait
{
    public static function names()
    {
        return array_column(static::cases(), 'name');
    }
}