<?php

declare(strict_types=1);

namespace App\Support\Plamod;

final class PlamodFutureArrivalBatchKey
{
    public static function make(?string $offerId, string $name, ?string $arrivalDate): string
    {
        $offer = trim((string) $offerId);
        if ($offer !== '') {
            return 'offer:'.$offer;
        }

        $normalizedName = mb_strtolower(trim($name));
        $date = trim((string) $arrivalDate);
        if ($date === '') {
            $date = 'unknown-date';
        }

        return 'name:'.$normalizedName.'|'.$date;
    }

    public static function isBandaiHobby(string $name): bool
    {
        return (bool) preg_match('/bandai\s+hobby/iu', $name);
    }
}
