<?php

declare(strict_types=1);

namespace App\Support\Shopify;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

final class ShopifyPublicBodyHtmlSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'code', 'hr',
    ];

    /** @var list<string> */
    private const DROP_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form',
        'input', 'button', 'textarea', 'select', 'option', 'svg',
    ];

    /** @var list<string> */
    private const PUBLIC_LINK_HOSTS = [
        'operationvstudio.com',
        'bandai-hobby.net',
        'bandai.com',
        'goodsmile.info',
        'goodsmile.com',
        'kotobukiya.co.jp',
        'kotous.com',
        'wavecorp.jp',
        'mrhobby.com',
        'dspiae.com',
        'stedi.ca',
    ];

    private const SOURCE_MERCHANT_PATTERN = <<<'REGEX'
        (?:Fuwa\s+Fuwa\s+Land|HobbyLink\s+Japan|HLJ|Plamod|Gundam\s+Hangar|Gundam\s+Planet|Newtype|Argama\s+Hobby|Panda\s+Hobby|Hobby\s+Bee)
        REGEX;

    private const UNAMBIGUOUS_MERCHANT_PATTERN = <<<'REGEX'
        (?:Fuwa\s+Fuwa\s+Land|HobbyLink\s+Japan|HLJ|Plamod|Gundam\s+Hangar|Gundam\s+Planet|Argama\s+Hobby|Panda\s+Hobby|Hobby\s+Bee)
        REGEX;

    public function sanitize(string $html): string
    {
        $html = trim(str_replace('Â ', ' ', $html));
        if ($html === '') {
            return '';
        }

        $document = $this->loadFragment($html);
        $root = (new DOMXPath($document))->query('//*[@id="shopify-public-body-root"]')?->item(0);
        if (! $root instanceof DOMElement) {
            return '';
        }

        $this->sanitizeChildren($root);
        $this->removeEmptyElements($root);

        return $this->innerHtml($root);
    }

    private function loadFragment(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML(
                '<?xml encoding="utf-8" ?><div id="shopify-public-body-root">'.$html.'</div>',
                LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document;
    }

    private function sanitizeChildren(DOMElement $root): void
    {
        $nodes = $this->descendants($root);
        foreach (array_reverse($nodes) as $node) {
            if ($node instanceof DOMComment) {
                $node->parentNode?->removeChild($node);

                continue;
            }

            if ($node instanceof DOMText) {
                $node->nodeValue = $this->sanitizeText($node->nodeValue ?? '');

                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT_TAGS, true)) {
                $node->parentNode?->removeChild($node);

                continue;
            }

            if ($tag === 'a') {
                $this->sanitizeLink($node);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->unwrap($node);

                continue;
            }

            $this->removeAttributes($node);
        }
    }

    /**
     * @return list<DOMNode>
     */
    private function descendants(DOMElement $root): array
    {
        $nodes = [];
        $list = (new DOMXPath($root->ownerDocument))->query('.//node()', $root);
        if ($list === false) {
            return [];
        }

        foreach ($list as $node) {
            $nodes[] = $node;
        }

        return $nodes;
    }

    private function sanitizeLink(DOMElement $link): void
    {
        $href = trim($link->getAttribute('href'));
        $publicHref = $this->publicUrl($href);
        if ($publicHref === null) {
            $this->unwrap($link);

            return;
        }

        $title = trim($link->getAttribute('title'));
        $this->removeAttributes($link);
        $link->setAttribute('href', $publicHref);
        if ($title !== '') {
            $link->setAttribute('title', $title);
        }
        if (str_starts_with($publicHref, 'http')) {
            $link->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private function publicUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (str_starts_with($url, '/') || str_starts_with($url, '#')) {
            return $url;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(preg_replace('/^www\./', '', (string) $parts['host']) ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || ! $this->isPublicHost($host)) {
            return null;
        }

        $query = $this->publicQuery(is_string($parts['query'] ?? null) ? $parts['query'] : '');
        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';
        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '';
        $fragment = is_string($parts['fragment'] ?? null) && $parts['fragment'] !== ''
            ? '#'.$parts['fragment']
            : '';

        return "{$scheme}://{$host}{$port}{$path}".($query !== '' ? '?'.$query : '').$fragment;
    }

    private function isPublicHost(string $host): bool
    {
        foreach (self::PUBLIC_LINK_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    private function publicQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        parse_str($query, $parameters);
        foreach (array_keys($parameters) as $key) {
            $normalized = strtolower((string) $key);
            if (str_starts_with($normalized, 'utm_')
                || in_array($normalized, ['gclid', 'fbclid', 'ref', 'affiliate', 'source'], true)
            ) {
                unset($parameters[$key]);
            }
        }

        return http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    private function sanitizeText(string $text): string
    {
        $text = preg_replace(
            '~\bCaution\s+to\s+all\s+customers\b.*$~isu',
            '',
            $text,
        ) ?? $text;
        $text = preg_replace(
            '~^\s*(?:the\s+)?(?:expansion|details|more\s+information)\b[^.!?]{0,160}\b(?:at|here)\s*:?\s*$~iu',
            '',
            $text,
        ) ?? $text;

        $merchant = self::UNAMBIGUOUS_MERCHANT_PATTERN;
        $text = preg_replace(
            '~(^|[.!?])\s*[^.!?]*\b'.$merchant.'\b[^.!?]*(?:[.!?]+|$)~iu',
            '$1',
            $text,
        ) ?? $text;

        $merchant = self::SOURCE_MERCHANT_PATTERN;
        $text = preg_replace(
            '~\b(?:shop|order|buy|available)\b[^.!?]{0,240}\b'.$merchant.'\b[^.!?]*(?:[.!?]+|$)~iu',
            '',
            $text,
        ) ?? $text;
        $text = preg_replace(
            '~\b(?:source|courtesy|provided\s+by|content\s+from)\s*:?\s*(?:https?://\S+|'.$merchant.')[^.!?]*(?:[.!?]+|$)~iu',
            '',
            $text,
        ) ?? $text;
        $text = preg_replace_callback(
            '~https?://[^\s<]+~iu',
            function (array $match): string {
                $url = rtrim((string) $match[0], '.,;:!?)]');
                $trailing = substr((string) $match[0], strlen($url));
                $public = $this->publicUrl($url);

                return $public !== null ? $public.$trailing : '';
            },
            $text,
        ) ?? $text;
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

        return $text;
    }

    private function removeAttributes(DOMElement $element): void
    {
        while ($element->attributes->length > 0) {
            $attribute = $element->attributes->item(0);
            if ($attribute === null) {
                break;
            }

            $element->removeAttributeNode($attribute);
        }
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }

    private function removeEmptyElements(DOMElement $root): void
    {
        foreach (array_reverse($this->descendants($root)) as $node) {
            if (! $node instanceof DOMElement || in_array(strtolower($node->tagName), ['br', 'hr'], true)) {
                continue;
            }
            if (trim((string) $node->textContent) === '') {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    private function innerHtml(DOMElement $root): string
    {
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $root->ownerDocument->saveHTML($child);
        }

        $html = preg_replace('/[ \t\r\n]+/', ' ', $html) ?? $html;

        return trim($html);
    }
}
