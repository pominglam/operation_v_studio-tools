<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DTOs\Products\ModelKitSeriesProposal;
use App\Models\Product;
use App\Support\Products\ModelKitSeriesCatalog;
use App\Support\Products\Storefront\StorefrontTag;

final class ModelKitSeriesInferenceService
{
    public function infer(Product $product, string $searchableText): ?ModelKitSeriesProposal
    {
        $text = mb_strtoupper($searchableText);
        $sku = mb_strtoupper(trim((string) $product->sku));
        if (in_array($sku, ['MS-03', 'MS-06'], true)) {
            return null;
        }

        $skuOverride = ModelKitSeriesCatalog::inferenceSkuSeriesOverrides()[$sku] ?? null;
        if ($skuOverride !== null) {
            return $this->proposalForErpSeries($skuOverride, 'sku_override', 'sku:'.$sku);
        }

        if ($this->isLockedFranchiseLine($product) || ModelKitSeriesCatalog::textLooksLikeSuperRobotWars($text)) {
            return $this->inferForLockedLine($product, $text);
        }

        $buildLine = $this->inferBuildShowLine($product, $text);
        if ($buildLine !== null) {
            return $this->refineProposal($product, $buildLine);
        }

        $sdSeries = $this->inferSdParentSeries($product, $text);
        if ($sdSeries !== null) {
            return $this->refineProposal($product, $sdSeries);
        }

        $sublineProposal = $this->inferFromSubline($product, highConfidenceOnly: true);
        if ($sublineProposal !== null) {
            return $this->refineProposal($product, $sublineProposal);
        }

        foreach (ModelKitSeriesCatalog::inferenceRules() as $rule) {
            if ($rule['ruleId'] === '0079' && $this->textIndicates0080($text)) {
                continue;
            }

            if ($this->shouldSkipMsSeriesRuleForSdParent($product, $text, $rule['ruleId'])) {
                continue;
            }

            foreach ($rule['patterns'] as $pattern) {
                if (! $this->matches($text, $pattern)) {
                    continue;
                }

                $erpSeries = ModelKitSeriesCatalog::erpSeriesForTagSlug($rule['tagSlug']);
                if ($erpSeries === null) {
                    continue;
                }

                $proposal = new ModelKitSeriesProposal(
                    erpSeries: $erpSeries,
                    tagSlug: $rule['tagSlug'],
                    ruleId: $rule['ruleId'],
                    confidence: $rule['confidence'],
                    evidence: 'title:'.$pattern,
                );

                return $this->refineProposal($product, $proposal);
            }
        }

        $sublineFallback = $this->inferFromSubline($product, highConfidenceOnly: false);
        if ($sublineFallback !== null) {
            return $this->refineProposal($product, $sublineFallback);
        }

        return null;
    }

    public function refineProposal(
        Product $product,
        ModelKitSeriesProposal $proposal,
        ?ModelKitSeriesProposal $rulesProposal = null,
    ): ModelKitSeriesProposal {
        $proposal = $this->applyBuildShowLineGuard($product, $proposal);
        $proposal = $this->applyEndlessWaltzToWing($proposal);
        $proposal = $this->applyOperatorSeriesCollapse($proposal);

        if ($rulesProposal !== null && $proposal->erpSeries === $rulesProposal->erpSeries) {
            return $proposal;
        }

        return $proposal;
    }

    private function inferFromSubline(Product $product, bool $highConfidenceOnly): ?ModelKitSeriesProposal
    {
        $subline = mb_strtolower(trim((string) ($product->subline ?? '')));
        $hint = ModelKitSeriesCatalog::sublineSeriesHints()[$subline] ?? null;
        if ($hint === null) {
            return null;
        }

        if ($highConfidenceOnly && $hint['confidence'] !== 'high') {
            return null;
        }

        $erpSeries = ModelKitSeriesCatalog::erpSeriesForTagSlug($hint['tagSlug']);
        if ($erpSeries === null) {
            return null;
        }

        return new ModelKitSeriesProposal(
            erpSeries: $erpSeries,
            tagSlug: $hint['tagSlug'],
            ruleId: 'subline:'.$subline,
            confidence: $hint['confidence'],
            evidence: 'subline:'.$subline,
        );
    }

    public function searchableText(Product $product): string
    {
        return mb_strtoupper(implode(' ', array_filter([
            $product->sku,
            $product->description,
            $product->type,
            $product->brand,
            $product->vendor,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '')));
    }

    public function normalizeStoredSeries(?string $series): ?string
    {
        if ($series === null || trim($series) === '') {
            return null;
        }

        $slug = StorefrontTag::slugify($series);
        if ($slug === null) {
            return ModelKitSeriesCatalog::collapseOperatorErpSeries(trim($series));
        }

        $canonical = ModelKitSeriesCatalog::erpSeriesForTagSlug($slug) ?? trim($series);

        return ModelKitSeriesCatalog::collapseOperatorErpSeries($canonical);
    }

    public function tagSlugForErpSeries(?string $series): ?string
    {
        if ($series === null || trim($series) === '') {
            return null;
        }

        $collapsed = ModelKitSeriesCatalog::collapseOperatorErpSeries(trim($series)) ?? trim($series);
        $slug = StorefrontTag::slugify($collapsed);
        if ($slug === null) {
            return null;
        }

        if (ModelKitSeriesCatalog::erpSeriesForTagSlug($slug) !== null) {
            return $slug;
        }

        return $slug;
    }

    private function isLockedFranchiseLine(Product $product): bool
    {
        $line = mb_strtolower(trim((string) ($product->product_line ?? '')));
        $franchise = mb_strtolower(trim((string) ($product->franchise ?? '')));

        return str_contains($line, 'super robot wars')
            || str_contains($franchise, 'super robot wars');
    }

    private function inferForLockedLine(Product $product, string $text): ?ModelKitSeriesProposal
    {
        if (! $this->isLockedFranchiseLine($product) && ! ModelKitSeriesCatalog::textLooksLikeSuperRobotWars($text)) {
            return null;
        }

        $erpSeries = ModelKitSeriesCatalog::erpSeriesForTagSlug('super_robot_wars');
        if ($erpSeries === null) {
            return null;
        }

        return new ModelKitSeriesProposal(
            erpSeries: $erpSeries,
            tagSlug: 'super_robot_wars',
            ruleId: 'srw_line',
            confidence: 'high',
            evidence: 'super_robot_wars',
        );
    }

    private function inferBuildShowLine(Product $product, string $text): ?ModelKitSeriesProposal
    {
        if ($this->isBuildShowKit($product, $text)) {
            return $this->buildShowProposal($product, $text);
        }

        $stored = ModelKitSeriesCatalog::collapseOperatorErpSeries(trim((string) ($product->series ?? '')));
        if ($stored === 'Gundam Build Fighters') {
            return $this->proposalForErpSeries($stored, 'stored:build_fighters', 'stored:build_fighters');
        }
        if ($stored === 'Gundam Build Divers' || $stored === 'Gundam Build Divers Re:Rise') {
            return $this->proposalForErpSeries(
                str_contains(mb_strtoupper($text), 'RE:RISE') || str_contains(mb_strtoupper($text), 'RERISE')
                    ? 'Gundam Build Divers Re:Rise'
                    : 'Gundam Build Divers',
                'stored:build_divers',
                'stored:build_divers',
            );
        }

        return null;
    }

    private function applyBuildShowLineGuard(Product $product, ModelKitSeriesProposal $proposal): ModelKitSeriesProposal
    {
        if (! $this->isBuildShowKit($product, $this->searchableText($product))) {
            return $proposal;
        }

        $locked = $this->buildShowProposal($product, $this->searchableText($product));
        if ($locked === null) {
            return $proposal;
        }

        if ($proposal->erpSeries === $locked->erpSeries) {
            return $proposal;
        }

        return $locked;
    }

    private function applyEndlessWaltzToWing(ModelKitSeriesProposal $proposal): ModelKitSeriesProposal
    {
        $collapsed = ModelKitSeriesCatalog::collapseOperatorErpSeries($proposal->erpSeries);
        if ($collapsed === null || $collapsed === $proposal->erpSeries) {
            return $proposal;
        }

        return new ModelKitSeriesProposal(
            erpSeries: $collapsed,
            tagSlug: ModelKitSeriesCatalog::operatorTagSlugForErpSeries($collapsed),
            ruleId: 'guard:ew→wing',
            confidence: 'high',
            evidence: 'guard:ew→wing',
        );
    }

    private function applyOperatorSeriesCollapse(ModelKitSeriesProposal $proposal): ModelKitSeriesProposal
    {
        $collapsed = ModelKitSeriesCatalog::collapseOperatorErpSeries($proposal->erpSeries);
        if ($collapsed === null || $collapsed === $proposal->erpSeries) {
            return $proposal;
        }

        return new ModelKitSeriesProposal(
            erpSeries: $collapsed,
            tagSlug: ModelKitSeriesCatalog::operatorTagSlugForErpSeries($collapsed),
            ruleId: 'collapse:operator_series',
            confidence: $proposal->confidence,
            evidence: $proposal->evidence,
        );
    }

    private function isBuildShowKit(Product $product, string $text): bool
    {
        $subline = mb_strtolower(trim((string) ($product->subline ?? '')));
        if (in_array($subline, ['hgbf', 'hgbft', 'sdbf', 'hgbc', 'hgbd', 'hgbd:r'], true)) {
            return true;
        }

        $name = mb_strtoupper(trim((string) $product->description));

        return preg_match('/^(HGBF|HGBD|HGBD:R|SDBF|HGBC)\b/', $name) === 1
            || preg_match('/\bGUNDAM BUILD (?:FIGHTERS|DIVERS)\b/', $text) === 1;
    }

    private function buildShowProposal(Product $product, string $text): ?ModelKitSeriesProposal
    {
        $subline = mb_strtolower(trim((string) ($product->subline ?? '')));
        $name = mb_strtoupper(trim((string) $product->description));

        if (in_array($subline, ['hgbd:r'], true) || preg_match('/^(HGBD:R)\b/', $name) === 1
            || (str_contains($text, 'BUILD DIVERS') && (str_contains($text, 'RE:RISE') || str_contains($text, 'RERISE')))) {
            return $this->proposalForErpSeries('Gundam Build Divers Re:Rise', 'line:hgbd:r', 'line:build_divers_rerise');
        }

        if (in_array($subline, ['hgbd'], true) || preg_match('/^(HGBD)\b/', $name) === 1
            || str_contains($text, 'BUILD DIVERS')) {
            return $this->proposalForErpSeries('Gundam Build Divers', 'line:hgbd', 'line:build_divers');
        }

        return $this->proposalForErpSeries('Gundam Build Fighters', 'line:hgbf', 'line:build_fighters');
    }

    private function proposalForErpSeries(string $erpSeries, string $ruleId, string $evidence): ModelKitSeriesProposal
    {
        $collapsed = ModelKitSeriesCatalog::collapseOperatorErpSeries($erpSeries) ?? $erpSeries;

        return new ModelKitSeriesProposal(
            erpSeries: $collapsed,
            tagSlug: ModelKitSeriesCatalog::operatorTagSlugForErpSeries($collapsed),
            ruleId: $ruleId,
            confidence: 'high',
            evidence: $evidence,
        );
    }

    private function textIndicates0080(string $text): bool
    {
        return str_contains($text, '0080')
            || str_contains($text, 'WAR IN THE POCKET')
            || str_contains($text, 'GM SNIPER')
            || str_contains($text, 'GM COMMAND')
            || str_contains($text, 'ZAKU II FZ');
    }

    private function inferSdParentSeries(Product $product, string $text): ?ModelKitSeriesProposal
    {
        if (! $this->shouldUseSdParentSeries($product, $text)) {
            return null;
        }

        if (preg_match('/\bSANGOKU\b/', $text) === 1) {
            return $this->proposalForErpSeries('Gundam World Sangoku Soketsuden', 'sd_franchise:sangoku', 'sd_franchise:sangoku');
        }

        if (preg_match('/\bSDW\b|SD WORLD HEROES|SDW HEROES\b/', $text) === 1) {
            return $this->proposalForErpSeries('SD Gundam World Heroes', 'sd_franchise:sdw', 'sd_franchise:sdw');
        }

        return $this->proposalForErpSeries('SD Gundam', 'sd_subline:parent', 'sd_subline:parent');
    }

    private function shouldUseSdParentSeries(Product $product, string $text): bool
    {
        if ($this->isBuildShowKit($product, $text)) {
            return false;
        }

        $grade = mb_strtoupper(trim((string) ($product->grade ?? '')));
        if ($grade === 'SD') {
            return true;
        }

        $type = mb_strtoupper(trim((string) ($product->type ?? '')));
        if (in_array($type, ['SD', 'SDW', 'SDBF', 'BB'], true)) {
            return true;
        }

        if (preg_match('/\b(SD GUNDAM|SDG|EX-STANDARD|EX STANDARD|SDBF|SDW HEROES|SD WORLD HEROES|BB SENSHI|LEGENDBB|SANGOKU|MUSHA GUNDAM)\b/', $text) === 1) {
            return true;
        }

        $stored = ModelKitSeriesCatalog::collapseOperatorErpSeries(trim((string) ($product->series ?? '')));
        if (in_array($stored, ['SD Gundam', 'SD Gundam World Heroes', 'Gundam World Sangoku Soketsuden'], true)) {
            return true;
        }

        return false;
    }

    /**
     * @param  non-empty-string  $ruleId
     */
    private function shouldSkipMsSeriesRuleForSdParent(Product $product, string $text, string $ruleId): bool
    {
        if (! $this->shouldUseSdParentSeries($product, $text)) {
            return false;
        }

        $sdAllowed = ['sd_world_heroes', 'sd_sangoku', 'keroro', 'build_fighters', 'build_divers', 'build_divers_rerise', 'build_metaverse', 'seed', 'nextuc'];

        return ! in_array($ruleId, $sdAllowed, true);
    }

    private function matches(string $text, string $pattern): bool
    {
        $isRegex = str_starts_with($pattern, '\\')
            || str_contains($pattern, '\\b')
            || str_contains($pattern, '[')
            || str_contains($pattern, '(?:');

        if ($isRegex) {
            return preg_match('/'.$pattern.'/i', $text) === 1;
        }

        return str_contains($text, mb_strtoupper($pattern));
    }
}
