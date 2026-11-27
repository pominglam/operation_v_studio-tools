<?php

declare(strict_types=1);

namespace App\DTOs\Storefront;

final class ModelKitStorefrontIndexDocument
{
    /**
     * @param  array<int, ModelKitStorefrontIndexRow>  $products
     */
    public function __construct(
        public readonly string $generatedAt,
        public readonly array $products,
        public readonly string $imageCdnBase = '',
    ) {}

    /**
     * @return array{v: int, t: string, b?: string, p: array<int, array<string, mixed>>}
     */
    public function toCompactArray(): array
    {
        $payload = [
            'v' => 2,
            't' => $this->generatedAt,
            'p' => array_map(
                fn (ModelKitStorefrontIndexRow $row): array => $row->toCompactArray($this->imageCdnBase),
                $this->products,
            ),
        ];
        if ($this->imageCdnBase !== '') {
            $payload['b'] = $this->imageCdnBase;
        }

        return $payload;
    }
}
