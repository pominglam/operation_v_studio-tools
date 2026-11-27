<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchAliasKey
{
    public static function fromAlias(string $alias): string
    {
        return mb_strtolower(trim($alias), 'UTF-8');
    }
}
