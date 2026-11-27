<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\SpecialOrder;
use App\Services\SpecialOrders\SpecialOrderPricingCapsService;
use App\Support\Shopify\ShopifyDraftOrderAdminUrl;
use App\Support\SpecialOrders\SpecialOrderCompetitorPriceSites;
use App\Support\SpecialOrders\SpecialOrderContactMedia;
use App\Support\SpecialOrders\SpecialOrderCurrency;
use App\Support\SpecialOrders\SpecialOrderCustomerPricing;
use App\Support\SpecialOrders\SpecialOrderPayMerchandiserResolver;
use App\Support\SpecialOrders\SpecialOrderQuantity;
use App\Support\SpecialOrders\SpecialOrderReceiveDelayUnit;
use App\Support\SpecialOrders\SpecialOrderShippingCost;
use App\Support\SpecialOrders\SpecialOrderVisualKind;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SpecialOrder */
final class SpecialOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var SpecialOrderPricingCapsService $capsService */
        $capsService = app(SpecialOrderPricingCapsService::class);
        $caps = $capsService->getCaps();
        $quantity = SpecialOrderQuantity::fromOrder($this->quantity);
        $merchandiserCap = SpecialOrderQuantity::scaleCap($caps['merchandiser_commission_cap_cad'], $quantity);
        $opvCap = SpecialOrderQuantity::scaleCap($caps['opv_margin_cap_cad'], $quantity);

        return [
            'id' => $this->uuid,
            'customer_contact_media' => $this->customer_contact_media,
            'customer_contact_media_label' => SpecialOrderContactMedia::label((string) $this->customer_contact_media),
            'customer_contact_value' => $this->customer_contact_value,
            'product_name' => $this->product_name,
            'quantity' => $quantity,
            'vendor' => $this->vendor,
            'customer_visual' => $this->visualPayload(SpecialOrderVisualKind::CUSTOMER),
            'product_visual' => $this->visualPayload(SpecialOrderVisualKind::PRODUCT),
            'merchandiser_order_proof_visual' => $this->visualPayload(SpecialOrderVisualKind::MERCHANDISER_ORDER_PROOF),
            'product_cost_amount' => $this->product_cost_amount,
            'product_cost_currency' => $this->product_cost_currency,
            'product_cost_currency_label' => is_string($this->product_cost_currency)
                ? SpecialOrderCurrency::label($this->product_cost_currency)
                : null,
            'shipping_cost_amount' => $this->shipping_cost_amount,
            'shipping_cost_currency' => $this->shipping_cost_currency,
            'shipping_cost_input_mode' => SpecialOrderShippingCost::normalizeMode($this->shipping_cost_input_mode),
            'shipping_weight_kg' => $this->shipping_weight_kg,
            'shipping_cost_cad' => $this->shipping_cost_cad,
            'shipping_cost_per_kg_cny' => $this->shipping_cost_per_kg_cny,
            'shipping_cost_currency_label' => is_string($this->shipping_cost_currency)
                ? SpecialOrderCurrency::label($this->shipping_cost_currency)
                : null,
            'landed_cost_cad' => $this->landed_cost_cad,
            'product_fx_rate_to_cad' => $this->product_fx_rate_to_cad,
            'shipping_fx_rate_to_cad' => $this->shipping_fx_rate_to_cad,
            'fx_rate_date' => $this->fx_rate_date?->toDateString(),
            'receive_delay_amount' => $this->receive_delay_amount,
            'receive_delay_unit' => $this->receive_delay_unit,
            'receive_delay_unit_label' => is_string($this->receive_delay_unit)
                ? SpecialOrderReceiveDelayUnit::label($this->receive_delay_unit)
                : null,
            'receive_delay_days' => $this->receive_delay_days,
            'receive_delay_label' => SpecialOrderReceiveDelayUnit::formatLabel(
                is_int($this->receive_delay_amount) ? $this->receive_delay_amount : null,
                is_string($this->receive_delay_unit) ? $this->receive_delay_unit : null,
            ),
            'actual_product_cost_amount' => $this->actual_product_cost_amount,
            'actual_product_cost_currency' => $this->actual_product_cost_currency,
            'actual_product_cost_currency_label' => is_string($this->actual_product_cost_currency)
                ? SpecialOrderCurrency::label($this->actual_product_cost_currency)
                : null,
            'actual_shipping_cost_amount' => $this->actual_shipping_cost_amount,
            'actual_shipping_cost_currency' => $this->actual_shipping_cost_currency,
            'actual_shipping_cost_input_mode' => SpecialOrderShippingCost::normalizeMode(
                $this->actual_shipping_cost_input_mode,
            ),
            'actual_shipping_weight_kg' => $this->actual_shipping_weight_kg,
            'actual_shipping_cost_cad' => $this->actual_shipping_cost_cad,
            'actual_shipping_cost_per_kg_cny' => $this->actual_shipping_cost_per_kg_cny,
            'actual_shipping_cost_currency_label' => is_string($this->actual_shipping_cost_currency)
                ? SpecialOrderCurrency::label($this->actual_shipping_cost_currency)
                : null,
            'actual_landed_cost_cad' => $this->actual_landed_cost_cad,
            'actual_product_fx_rate_to_cad' => $this->actual_product_fx_rate_to_cad,
            'actual_shipping_fx_rate_to_cad' => $this->actual_shipping_fx_rate_to_cad,
            'actual_fx_rate_date' => $this->actual_fx_rate_date?->toDateString(),
            'actual_receive_delay_amount' => $this->actual_receive_delay_amount,
            'actual_receive_delay_unit' => $this->actual_receive_delay_unit,
            'actual_receive_delay_unit_label' => is_string($this->actual_receive_delay_unit)
                ? SpecialOrderReceiveDelayUnit::label($this->actual_receive_delay_unit)
                : null,
            'actual_receive_delay_days' => $this->actual_receive_delay_days,
            'actual_receive_delay_label' => SpecialOrderReceiveDelayUnit::formatLabel(
                is_int($this->actual_receive_delay_amount) ? $this->actual_receive_delay_amount : null,
                is_string($this->actual_receive_delay_unit) ? $this->actual_receive_delay_unit : null,
            ),
            'actual_arrival_at' => $this->actual_arrival_at?->toDateString(),
            'quote_status' => $this->isQuoted() ? 'quoted' : 'pending',
            'merchandiser_price_multiplier' => $this->formatMultiplier($this->merchandiser_price_multiplier),
            'merchandiser_price_cad' => $this->merchandiser_price_cad,
            'formula_merchandiser_price_cad' => SpecialOrderCustomerPricing::formulaPrice(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                $this->formatMultiplier($this->merchandiser_price_multiplier),
                SpecialOrderCustomerPricing::DEFAULT_MERCHANDISER_MULTIPLIER,
            ),
            'effective_merchandiser_multiplier' => SpecialOrderCustomerPricing::effectiveMultiplier(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                is_string($this->merchandiser_price_cad) ? $this->merchandiser_price_cad : null,
            ),
            'merchandiser_commission_cad' => SpecialOrderCustomerPricing::merchandiserCommission(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                is_string($this->merchandiser_price_cad) ? $this->merchandiser_price_cad : null,
                is_string($this->merchandiser_commission_override_cad) ? $this->merchandiser_commission_override_cad : null,
                $this->formatMultiplier($this->merchandiser_price_multiplier),
                $merchandiserCap,
            ),
            'merchandiser_commission_override_cad' => $this->merchandiser_commission_override_cad,
            'our_price_multiplier' => $this->formatMultiplier($this->our_price_multiplier),
            'customer_price_cad' => $this->customer_price_cad,
            'formula_selling_price_cad' => SpecialOrderCustomerPricing::formulaSellingPriceCad(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                is_string($this->merchandiser_price_cad) ? $this->merchandiser_price_cad : null,
                is_string($this->merchandiser_commission_override_cad) ? $this->merchandiser_commission_override_cad : null,
                $this->formatMultiplier($this->merchandiser_price_multiplier),
                $this->formatMultiplier($this->our_price_multiplier),
                is_string($this->our_commission_override_cad) ? $this->our_commission_override_cad : null,
                $opvCap,
                $merchandiserCap,
            ),
            'formula_our_price_cad' => SpecialOrderCustomerPricing::formulaPrice(
                SpecialOrderCustomerPricing::opvSpread(
                    is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                    is_string($this->merchandiser_price_cad) ? $this->merchandiser_price_cad : null,
                    is_string($this->merchandiser_commission_override_cad) ? $this->merchandiser_commission_override_cad : null,
                    $this->formatMultiplier($this->merchandiser_price_multiplier),
                    $merchandiserCap,
                ),
                $this->formatMultiplier($this->our_price_multiplier),
                SpecialOrderCustomerPricing::DEFAULT_OUR_MULTIPLIER,
            ),
            'effective_our_multiplier' => SpecialOrderCustomerPricing::effectiveMultiplier(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                is_string($this->customer_price_cad) ? $this->customer_price_cad : null,
            ),
            'our_commission_cad' => SpecialOrderCustomerPricing::ourCommission(
                is_string($this->landed_cost_cad) ? $this->landed_cost_cad : null,
                is_string($this->merchandiser_price_cad) ? $this->merchandiser_price_cad : null,
                is_string($this->customer_price_cad) ? $this->customer_price_cad : null,
                is_string($this->our_commission_override_cad) ? $this->our_commission_override_cad : null,
                $this->formatMultiplier($this->merchandiser_price_multiplier),
                $this->formatMultiplier($this->our_price_multiplier),
                is_string($this->merchandiser_commission_override_cad) ? $this->merchandiser_commission_override_cad : null,
                $opvCap,
                $merchandiserCap,
            ),
            'our_commission_override_cad' => $this->our_commission_override_cad,
            'deposit_percent' => $this->formatPercent($this->deposit_percent),
            'deposit_amount_cad' => SpecialOrderCustomerPricing::depositAmount(
                is_string($this->customer_price_cad) ? $this->customer_price_cad : null,
                $this->formatPercent($this->deposit_percent),
                is_string($this->deposit_amount_override_cad) ? $this->deposit_amount_override_cad : null,
            ),
            'deposit_amount_override_cad' => $this->deposit_amount_override_cad,
            'balance_cad' => SpecialOrderCustomerPricing::balance(
                is_string($this->customer_price_cad) ? $this->customer_price_cad : null,
                $this->formatPercent($this->deposit_percent),
                is_string($this->deposit_amount_override_cad) ? $this->deposit_amount_override_cad : null,
            ),
            'pricing_status' => $this->isPriced() ? 'priced' : 'pending',
            'offer_locked_at' => $this->customer_offer_locked_at?->toIso8601String(),
            'customer_considering_at' => $this->customer_considering_at?->toIso8601String(),
            'deposit_received_at' => $this->deposit_received_at?->toIso8601String(),
            'balance_received_at' => $this->balance_received_at?->toIso8601String(),
            'cash_received_cad' => $this->cash_received_cad,
            'cash_received_at' => $this->cash_received_at?->toIso8601String(),
            'shopify_invoices' => $this->shopifyInvoicesPayload(),
            'pay_merchandiser_cad' => $this->merchandiser_ordered_at !== null
                ? SpecialOrderPayMerchandiserResolver::payMerchandiserCad($this->resource, $caps)
                : null,
            'merchandiser_ordered_at' => $this->merchandiser_ordered_at?->toIso8601String(),
            'merchandiser_paid_at' => $this->merchandiser_paid_at?->toIso8601String(),
            'estimated_arrival_at' => $this->estimated_arrival_at?->toDateString(),
            'product_received_at' => $this->product_received_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'competitor_prices_product_name' => $this->competitor_prices_product_name,
            'competitor_price_quotes' => $this->competitorPriceQuotesPayload(),
            'competitor_prices_fetched_at' => $this->competitor_prices_fetched_at?->toIso8601String(),
            'competitor_prices_refresh_status' => $this->competitor_prices_refresh_status,
            'competitor_prices_refresh_scope' => $this->competitor_prices_refresh_scope,
            'competitor_prices_refresh_error' => $this->competitor_prices_refresh_error,
            'competitor_prices_target_sites' => SpecialOrderCompetitorPriceSites::siteOptionsForScope(
                $this->competitor_prices_refresh_scope
                    ?? ($this->competitor_prices_fetched_at !== null
                        ? SpecialOrderCompetitorPriceSites::SCOPE_FULL
                        : SpecialOrderCompetitorPriceSites::SCOPE_FAST),
            ),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function visualPayload(string $kind): ?array
    {
        $path = SpecialOrderVisualKind::pathOn($this->resource, $kind);
        if ($path === null) {
            return null;
        }

        $filename = SpecialOrderVisualKind::filenameOn($this->resource, $kind);
        $mime = SpecialOrderVisualKind::mimeOn($this->resource, $kind);

        return [
            'url' => '/api/v1/special-orders/'.$this->uuid.'/visuals/'.$kind,
            'filename' => $filename,
            'mime_type' => $mime,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function competitorPriceQuotesPayload(): array
    {
        if (! is_array($this->competitor_price_quotes_json)) {
            return [];
        }

        $quotes = [];
        foreach (array_values($this->competitor_price_quotes_json) as $quote) {
            if (! is_array($quote)) {
                continue;
            }

            $siteKey = is_string($quote['site_key'] ?? null) ? $quote['site_key'] : '';
            if ($siteKey !== '' && ! isset($quote['site_url'])) {
                $quote['site_url'] = SpecialOrderCompetitorPriceSites::siteUrl($siteKey);
            }

            $quotes[] = $quote;
        }

        return $quotes;
    }

    private function formatMultiplier(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function formatPercent(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /** @return array<string, mixed> */
    private function shopifyInvoicesPayload(): array
    {
        return [
            'customer_gid' => $this->shopify_customer_gid,
            'deposit' => $this->shopifyInvoicePartPayload(
                $this->shopify_deposit_draft_order_gid,
                $this->shopify_deposit_draft_order_legacy_id,
                $this->shopify_deposit_draft_order_name,
                $this->shopify_deposit_invoice_url,
                $this->shopify_deposit_invoice_sent_at,
            ),
            'balance' => $this->shopifyInvoicePartPayload(
                $this->shopify_balance_draft_order_gid,
                $this->shopify_balance_draft_order_legacy_id,
                $this->shopify_balance_draft_order_name,
                $this->shopify_balance_invoice_url,
                $this->shopify_balance_invoice_sent_at,
            ),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function shopifyInvoicePartPayload(
        ?string $gid,
        ?string $legacyId,
        ?string $name,
        ?string $invoiceUrl,
        mixed $sentAt,
    ): ?array {
        if ($gid === null || $gid === '') {
            return null;
        }

        return [
            'draft_order_gid' => $gid,
            'draft_order_legacy_id' => $legacyId,
            'draft_order_name' => $name,
            'admin_url' => ShopifyDraftOrderAdminUrl::forLegacyId($legacyId),
            'invoice_url' => $invoiceUrl,
            'sent_at' => $sentAt?->toIso8601String(),
        ];
    }
}
