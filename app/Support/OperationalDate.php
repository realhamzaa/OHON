<?php

namespace App\Support;

class OperationalDate
{
    public static function timezone(): string
    {
        return config('ohon.timezone') ?: config('app.timezone');
    }

    public static function utcBoundary(string $date, bool $nextDay = false): \Carbon\CarbonImmutable
    {
        $day = \Carbon\CarbonImmutable::parse($date, self::timezone());

        return ($nextDay ? $day->addDay() : $day)->utc();
    }

    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }
}
