<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Media;

final class ShopifyProductMediaFailureClassifier
{
    /**
     * @param  array<int, array{code: string, message: string, details: string}>  $errors
     */
    public function isFileSizeLimitFailure(array $errors): bool
    {
        foreach ($errors as $error) {
            $text = strtolower($error['code'].' '.$error['message'].' '.$error['details']);
            if (str_contains($text, 'too large') || str_contains($text, 'file size') || str_contains($text, '20mb')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array{code: string, message: string, details: string}>  $errors
     */
    public function normalizeMediaErrors(array $rawErrors): array
    {
        $errors = [];
        foreach ($rawErrors as $error) {
            if (! is_array($error)) {
                continue;
            }

            $errors[] = [
                'code' => is_string($error['code'] ?? null) ? trim($error['code']) : '',
                'message' => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                'details' => is_string($error['details'] ?? null) ? trim($error['details']) : '',
            ];
        }

        return $errors;
    }
}
