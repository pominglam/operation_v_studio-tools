<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use DOMDocument;
use DOMElement;

final class MerchantCenterDirectFeedXmlSerializer
{
    private const string G_NS = 'http://base.google.com/ns/1.0';

    /**
     * @param  list<array<string, string>>  $items
     */
    public function serialize(string $shopUrl, string $channelTitle, array $items): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        $rss = $doc->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $rss->setAttribute('xmlns:g', self::G_NS);
        $doc->appendChild($rss);

        $channel = $doc->createElement('channel');
        $rss->appendChild($channel);

        $this->appendText($doc, $channel, 'title', $channelTitle);
        $this->appendText($doc, $channel, 'link', rtrim($shopUrl, '/'));
        $this->appendText($doc, $channel, 'description', 'Approved initial Google Merchant Center product batch.');

        foreach ($items as $item) {
            $itemEl = $doc->createElement('item');
            $channel->appendChild($itemEl);
            foreach ($item as $key => $value) {
                $this->appendGoogle($doc, $itemEl, $key, $value);
            }
        }

        $xml = $doc->saveXML();

        return is_string($xml) ? $xml : '';
    }

    private function appendText(DOMDocument $doc, DOMElement $parent, string $name, string $value): void
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);
    }

    private function appendGoogle(DOMDocument $doc, DOMElement $parent, string $localName, string $value): void
    {
        $el = $doc->createElementNS(self::G_NS, 'g:'.$localName);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);
    }
}
