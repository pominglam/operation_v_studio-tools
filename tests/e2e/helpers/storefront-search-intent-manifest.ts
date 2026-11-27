import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export type SearchIntentTitleMatch = 'grade_kit' | 'subline_kit' | 'product_guard' | 'product_token';

/** Operator review — Playwright skips the case; do not delete or weaken expectations without approval. */
export type SearchIntentRegressionReview = {
    status: 'flagged';
    reason: string;
    flaggedAt?: string;
    flaggedBy?: string;
};

export type SearchIntentSubmitCase = {
    id: string;
    name: string;
    submitQuery: string;
    expectPathContains: string;
    expectUrlQueryContains?: string;
    titleMatch?: SearchIntentTitleMatch;
    filterPhraseKey?: string;
    minVisibleProducts?: number;
    expectVisibleTextAny?: string[];
    expectAbsentVisibleTextAny?: string[];
    expectProductTokenSearch?: boolean;
    expectSearchResultsEmptyMessage?: boolean;
    expectListingCtaMin?: number;
    /** Click first in-stock Add to cart; expect cart drawer/count and no stuck .loading CTA. */
    expectAddToCartWorks?: boolean;
    expectProductImagesMin?: number;
    expectProductTokenPaginationHorizontal?: boolean;
    expectShopifyPaginationHiddenWhenFiltered?: boolean;
    maxSubmitToReadyMs?: number;
    surface?: 'template' | 'template-mobile';
    regressionReview?: SearchIntentRegressionReview;
};

export type SearchIntentCollectionHopCase = {
    id: string;
    name: string;
    submitQuery: string;
    expectPathContains: string;
    regressionReview?: SearchIntentRegressionReview;
};

export type SearchIntentDirectNavCase = {
    id: string;
    name: string;
    path: string;
    seedSessionDisplayQuery?: string;
    poisonSessionDisplayQuery?: string;
    expectSearchInputContains?: string;
    expectSearchInputMustNotContain?: string;
    titleMatch?: SearchIntentTitleMatch;
    filterPhraseKey?: string;
    minVisibleProducts?: number;
    expectVisibleTextAny?: string[];
    expectAbsentVisibleTextAny?: string[];
    expectListingCtaMin?: number;
    expectProductTokenPaginationHorizontal?: boolean;
    expectShopifyPaginationHiddenWhenFiltered?: boolean;
    expectProductTokenSearch?: boolean;
    expectSearchResultsEmptyMessage?: boolean;
    maxReadyMs?: number;
    regressionReview?: SearchIntentRegressionReview;
};

export type StorefrontSearchIntentManifest = {
    version: number;
    description?: string;
    submitCases: SearchIntentSubmitCase[];
    collectionHopCases?: SearchIntentCollectionHopCase[];
    directNavCases?: SearchIntentDirectNavCase[];
    mobileTemplateSubmitCaseIds?: string[];
};

function themeDocsRoot(): string {
    const fromEnv = process.env.OVS_SHOPIFY_THEME_PATH;
    if (fromEnv && fs.existsSync(fromEnv)) {
        return path.join(fromEnv, 'docs');
    }

    return path.resolve(__dirname, '../../../../ovs-shopify-theme/docs');
}

export function loadStorefrontSearchIntentManifest(): StorefrontSearchIntentManifest {
    const manifestPath = path.join(themeDocsRoot(), 'storefront-search-intent.manifest.json');
    const raw = fs.readFileSync(manifestPath, 'utf8');
    const parsed = JSON.parse(raw) as StorefrontSearchIntentManifest;

    if (!Array.isArray(parsed.submitCases)) {
        throw new Error('storefront-search-intent.manifest.json: submitCases must be an array');
    }

    return parsed;
}

export function flattenSearchIntentSubmitCases(
    manifest: StorefrontSearchIntentManifest,
): SearchIntentSubmitCase[] {
    const base = manifest.submitCases;
    const mobileIds = new Set(manifest.mobileTemplateSubmitCaseIds ?? []);
    const mobileClones = base
        .filter((row) => mobileIds.has(row.id))
        .map((row) => ({
            ...row,
            id: `${row.id}-mobile`,
            name: `${row.name} (mobile /search)`,
            surface: 'template-mobile' as const,
        }));

    return [...base.map((row) => ({ ...row, surface: row.surface ?? 'template' })), ...mobileClones];
}

export function flattenSearchIntentCollectionHopCases(
    manifest: StorefrontSearchIntentManifest,
): SearchIntentCollectionHopCase[] {
    return manifest.collectionHopCases ?? [];
}

export function flattenSearchIntentDirectNavCases(
    manifest: StorefrontSearchIntentManifest,
): SearchIntentDirectNavCase[] {
    return manifest.directNavCases ?? [];
}

export function isOperatorFlaggedCase(
    review?: SearchIntentRegressionReview,
): review is SearchIntentRegressionReview {
    return review?.status === 'flagged' && typeof review.reason === 'string' && review.reason.trim() !== '';
}

export function operatorFlaggedSkipTitle(baseTitle: string, review?: SearchIntentRegressionReview): string {
    if (!isOperatorFlaggedCase(review)) {
        return baseTitle;
    }

    return `[operator-flagged] ${baseTitle} — ${review.reason.trim()}`;
}
