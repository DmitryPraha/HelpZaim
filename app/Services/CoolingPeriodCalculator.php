<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;

class CoolingPeriodCalculator
{
    public const PERIOD_DAYS = 30;

    /**
     * @return array{cooling_period_days_left:?int,cooling_period_valid:bool}
     */
    public function calculate(?DateTimeInterface $contractDate, ?DateTimeInterface $today = null): array
    {
        if (! $contractDate) {
            return [
                'cooling_period_days_left' => null,
                'cooling_period_valid' => false,
            ];
        }

        $contractDay = DateTimeImmutable::createFromFormat('Y-m-d', $contractDate->format('Y-m-d'));
        $todayDay = DateTimeImmutable::createFromFormat('Y-m-d', ($today ?? new DateTimeImmutable())->format('Y-m-d'));

        if (! $contractDay || ! $todayDay) {
            return [
                'cooling_period_days_left' => null,
                'cooling_period_valid' => false,
            ];
        }

        $daysFromContract = (int) $contractDay->diff($todayDay)->format('%r%a');
        $daysLeft = self::PERIOD_DAYS - $daysFromContract;
        $isValid = $daysFromContract >= 0 && $daysLeft >= 0;

        return [
            'cooling_period_days_left' => $daysLeft,
            'cooling_period_valid' => $isValid,
        ];
    }
}
