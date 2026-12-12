<?php

declare(strict_types=1);

namespace App\Services\Integrations\Web;

use DOMElement;
use DOMNode;
use DOMXPath;

/** Run XPath queries that only ever give back elements, never text or namespace nodes. */
final class XPath
{
    /**
     * Get the elements a query finds; none when the query is invalid.
     *
     * @return list<DOMElement>
     */
    public static function elements(DOMXPath $xpath, string $query, ?DOMNode $context = null): array
    {
        $elements = [];

        foreach ($xpath->query($query, $context) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /** Get the first element a query finds, or null. */
    public static function first(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?DOMElement
    {
        return self::elements($xpath, $query, $context)[0] ?? null;
    }
}
