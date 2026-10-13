<?php

declare(strict_types=1);

use App\Models\SpecialOrder;
use App\Services\SpecialOrders\SpecialOrderOfferUnlockPolicy;
use Tests\TestCase;

uses(TestCase::class);

it('allows an ordered offer to unlock before payment invoice or receipt', function (): void {
    $order = (new SpecialOrder)->forceFill([
        'customer_offer_locked_at' => '2026-09-27 13:48:05',
        'merchandiser_ordered_at' => '2026-09-27 13:48:09',
        'deposit_received_at' => null,
        'balance_received_at' => null,
        'cash_received_cad' => '0.00',
        'shopify_deposit_draft_order_gid' => null,
        'shopify_balance_draft_order_gid' => null,
        'product_received_at' => null,
        'rejected_at' => null,
    ]);

    expect(fn () => (new SpecialOrderOfferUnlockPolicy)->assertCanUnlock($order))
        ->not->toThrow(\InvalidArgumentException::class);
});

it('blocks unlock after financial or receipt milestones', function (
    array $attributes,
    string $message,
): void {
    $order = (new SpecialOrder)->forceFill(array_merge([
        'deposit_received_at' => null,
        'balance_received_at' => null,
        'cash_received_cad' => '0.00',
        'shopify_deposit_draft_order_gid' => null,
        'shopify_balance_draft_order_gid' => null,
        'product_received_at' => null,
        'rejected_at' => null,
    ], $attributes));

    expect(fn () => (new SpecialOrderOfferUnlockPolicy)->assertCanUnlock($order))
        ->toThrow(\InvalidArgumentException::class, $message);
})->with([
    'deposit received' => [
        ['deposit_received_at' => '2026-09-27 14:00:00'],
        'Cannot unlock the offer after a customer payment is received.',
    ],
    'cash received' => [
        ['cash_received_cad' => '10.00'],
        'Cannot unlock the offer after a customer payment is received.',
    ],
    'balance received' => [
        ['balance_received_at' => '2026-09-27 14:30:00'],
        'Cannot unlock the offer after a customer payment is received.',
    ],
    'deposit invoice exists' => [
        ['shopify_deposit_draft_order_gid' => 'gid://shopify/DraftOrder/1'],
        'Cannot unlock the offer while a Shopify invoice exists.',
    ],
    'balance invoice exists' => [
        ['shopify_balance_draft_order_gid' => 'gid://shopify/DraftOrder/2'],
        'Cannot unlock the offer while a Shopify invoice exists.',
    ],
    'product received' => [
        ['product_received_at' => '2026-09-27 15:00:00'],
        'Cannot unlock the offer after the product is received.',
    ],
    'rejected' => [
        ['rejected_at' => '2026-09-27 16:00:00'],
        'Rejected orders cannot unlock the customer offer.',
    ],
]);
