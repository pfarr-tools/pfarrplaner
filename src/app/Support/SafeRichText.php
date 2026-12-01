<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\HtmlString;

/**
 * Sanitizes editor HTML before it is rendered in a browser context.
 */
class SafeRichText
{
    /** @var list<string> HTML elements supported by the rich-text handout editor. */
    private const ALLOWED_ELEMENTS = [
        'blockquote',
        'br',
        'code',
        'a',
        'em',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'hr',
        'li',
        'ol',
        'p',
        'pre',
        's',
        'strong',
        'sub',
        'sup',
        'u',
        'ul',
    ];

    /** @var list<string> Elements whose entire content must be discarded. */
    private const DROP_CONTENT_ELEMENTS = ['iframe', 'math', 'object', 'script', 'style', 'svg', 'template'];

    /**
     * Sanitize HTML to the formatting elements supported in public handouts.
     *
     * All element attributes are removed, which also removes event handlers and URL-bearing attributes.
     *
     * @param  string|null  $html  Untrusted rich-text HTML.
     * @return HtmlString Sanitized HTML marked safe for Blade output.
     */
    public static function sanitize(?string $html): HtmlString
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousLibxmlErrorSetting = libxml_use_internal_errors(true);
        try {
            $loaded = @$document->loadHTML(
                '<!doctype html><html><body><div id="safe-rich-text-root">'.($html ?? '').'</div></body></html>',
                LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrorSetting);
        }

        if (! $loaded) {
            return new HtmlString('');
        }

        $root = $document->getElementById('safe-rich-text-root');
        if (! $root instanceof DOMElement) {
            return new HtmlString('');
        }

        self::sanitizeChildren($root);

        $safeHtml = '';
        foreach ($root->childNodes as $child) {
            $safeHtml .= $document->saveHTML($child);
        }

        return new HtmlString($safeHtml);
    }

    /**
     * Sanitize every child of a node recursively.
     *
     * @param  DOMNode  $parent  Parent whose children are sanitized in place.
     */
    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes, false) as $child) {
            if (! $child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $parent->removeChild($child);
                }

                continue;
            }

            $tagName = strtolower($child->tagName);
            if (in_array($tagName, self::DROP_CONTENT_ELEMENTS, true)) {
                $parent->removeChild($child);

                continue;
            }

            self::sanitizeChildren($child);

            if (in_array($tagName, self::ALLOWED_ELEMENTS, true)) {
                foreach (iterator_to_array($child->attributes, false) as $attribute) {
                    if ($tagName === 'a' && $attribute->name === 'href' && self::isSafeHref($attribute->value)) {
                        continue;
                    }

                    $child->removeAttributeNode($attribute);
                }

                continue;
            }

            while ($child->firstChild !== null) {
                $parent->insertBefore($child->firstChild, $child);
            }
            $parent->removeChild($child);
        }
    }

    /**
     * Permit only relative or explicitly safe link protocols.
     *
     * @param  string  $href  Candidate link target.
     * @return bool Whether the link target is safe to preserve.
     */
    private static function isSafeHref(string $href): bool
    {
        if ($href === '' || preg_match('/[\\x00-\\x20\\x7f\\\\]/', $href) === 1) {
            return false;
        }

        $parts = parse_url($href);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme === '') {
            return ! str_starts_with($href, '//');
        }

        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}
