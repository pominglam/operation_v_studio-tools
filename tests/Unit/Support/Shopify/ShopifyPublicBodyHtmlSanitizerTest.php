<?php

declare(strict_types=1);

use App\Support\Shopify\ShopifyPublicBodyHtmlSanitizer;

it('removes supplier promotion unsafe html and competitor links while preserving product facts', function (): void {
    $before = <<<'HTML'
        <div class="source-copy" onclick="steal()">
            <p>A fully articulated 1/100 scale model kit. Order yours from Fuwa Fuwa Land, your trusted hobby store!</p>
            <p><a href="https://gundamhangar.com/products/phoenix?utm_source=feed">Phoenix expansion details</a></p>
            <p><a href="https://bandai-hobby.net/site/manual?id=42&utm_source=hlj">Official assembly guide</a></p>
            <script>window.privateToken = 'secret';</script>
            <iframe src="https://example.com"></iframe>
        </div>
        HTML;

    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize($before);

    expect($after)
        ->toContain('A fully articulated 1/100 scale model kit.')
        ->toContain('Phoenix expansion details')
        ->toContain('href="https://bandai-hobby.net/site/manual?id=42"')
        ->toContain('Official assembly guide')
        ->not->toContain('Fuwa Fuwa Land')
        ->not->toContain('gundamhangar.com')
        ->not->toContain('utm_source')
        ->not->toContain('onclick')
        ->not->toContain('<script')
        ->not->toContain('privateToken')
        ->not->toContain('<iframe');
});

it('removes bare source urls and attribution without deleting surrounding useful copy', function (): void {
    $before = <<<'HTML'
        <p>Includes waterslide decals and a display base. Source: https://www.hlj.com/product/BAN123?utm_campaign=scrape.</p>
        <p>Compatible with separately sold effect parts.</p>
        HTML;

    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize($before);

    expect($after)
        ->toContain('Includes waterslide decals and a display base.')
        ->toContain('Compatible with separately sold effect parts.')
        ->not->toContain('Source:')
        ->not->toContain('hlj.com')
        ->not->toContain('utm_campaign');
});

it('unwraps unsafe links but keeps their useful label', function (): void {
    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize(
        '<p>Read the <a href="javascript:alert(1)" style="color:red">safety instructions</a>.</p>',
    );

    expect($after)
        ->toContain('Read the safety instructions.')
        ->not->toContain('<a')
        ->not->toContain('javascript:')
        ->not->toContain('style=');
});

it('removes copied retailer fulfillment policies and keeps line-break text separated', function (): void {
    $before = <<<'HTML'
        <p>The expansion [Phoenix] is at:</p>
        <p><a href="https://gundamhangar.com/products/phoenix">https://gundamhangar.com/products/phoenix</a></p>
        <p>Includes the main figure.<br><br>Water-slide decals are included.<br><br>
        Caution to all customers: check the runners after receiving the kit so we can arrange replacement parts. After 30 days, returns or refunds are unavailable.</p>
        HTML;

    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize($before);

    expect($after)
        ->toContain('Includes the main figure.<br><br>Water-slide decals are included.')
        ->not->toContain('The expansion [Phoenix] is at:')
        ->not->toContain('<p></p>')
        ->not->toContain('Caution to all customers')
        ->not->toContain('replacement parts')
        ->not->toContain('returns or refunds');
});

it('removes the complete retailer sentence instead of leaving awkward fragments', function (): void {
    $before = <<<'HTML'
        <p>Armor parts include hard points for optional weapons.</p>
        <p>Watch HobbyLink Japan's Dave and Scott build the kit on YouTube!</p>
        <p>A display stand is sold separately.</p>
        HTML;

    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize($before);

    expect($after)
        ->toContain('Armor parts include hard points for optional weapons.')
        ->toContain('A display stand is sold separately.')
        ->not->toContain('Watch')
        ->not->toContain('HobbyLink Japan')
        ->not->toContain('Dave and Scott');
});

it('keeps editor line breaks so the storefront and shop app can render them', function (): void {
    $after = (new ShopifyPublicBodyHtmlSanitizer)->sanitize(
        '<p>Bandai&#39;s set.<br /><br />Features<br />- Zeta Gundam with 9 points of articulation</p>',
    );

    expect($after)
        ->toContain("Bandai's set.<br><br>Features<br>- Zeta Gundam with 9 points of articulation")
        ->not->toContain('Features - Zeta');
});
