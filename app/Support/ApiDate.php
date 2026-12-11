<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

class ApiDate
{
    /**
     * Formate une date-time en UTC ISO 8601 sans microsecondes (2026-12-07T08:30:00Z).
     */
    public static function toDateTimeString(?DateTimeInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return Carbon::instance($date)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * Formate une date en UTC (2026-12-07).
     */
    public static function toDateString(?DateTimeInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return Carbon::instance($date)->utc()->format('Y-m-d');
    }
}

