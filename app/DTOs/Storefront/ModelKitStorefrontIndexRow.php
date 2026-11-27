<?php

declare(strict_types=1);

namespace App\DTOs\Storefront;

final class ModelKitStorefrontIndexRow
{
    public function __construct(
        public readonly string $handle,
        public readonly string $title,
        public readonly string $image,
        public readonly int $priceCents,
        public readonly bool $available,
        public readonly bool $latestArrival,
        public readonly string $arrived,
        public readonly string $grade,
        public readonly string $sublines,
        public readonly string $series,
        public readonly string $lines,
        public readonly bool $preorderClosed = false,
        public readonly bool $openPreorder = false,
    ) {}

    /**
     * Compact keys keep the Shopify theme file small.
     *
     * @return array<string, mixed>
     */
    public function toCompactArray(string $imageCdnBase = ''): array
    {
        $payload = [
            'h' => $this->handle,
            't' => $this->title,
            'c' => $this->priceCents,
            'a' => $this->available ? 1 : 0,
            'la' => $this->latestArrival ? 1 : 0,
            'ar' => $this->arrived,
            'g' => $this->grade,
            'su' => $this->sublines,
            's' => $this->series,
            'l' => $this->lines,
        ];

        $image = $this->compactImage($imageCdnBase);
        if ($image !== '') {
            $payload['i'] = $image;
        }
        if ($this->preorderClosed) {
            $payload['pc'] = 1;
        }
        if ($this->openPreorder) {
            $payload['op'] = 1;
        }

        return $payload;
    }

    private function compactImage(string $imageCdnBase): string
    {
        $image = trim($this->image);
        if ($image === '') {
            return '';
        }
        if ($imageCdnBase !== '' && str_starts_with($image, $imageCdnBase)) {
            $relative = substr($image, strlen($imageCdnBase));
            $relative = strtok($relative, '?') ?: $relative;

            return $relative !== false && $relative !== '' ? $relative : $image;
        }

        return $image;
    }
}
