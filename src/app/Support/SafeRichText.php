<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitizes editor HTML before it is rendered in a browser context.
 */
class SafeRichText
{
    /**
     * Sanitize HTML to the formatting elements supported in public handouts.
     *
     * @param  string|null  $html  Untrusted rich-text HTML.
     * @return HtmlString Sanitized HTML marked safe for Blade output.
     */
    public static function sanitize(?string $html): HtmlString
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('a', ['href'])
            ->allowElement('blockquote')
            ->allowElement('br')
            ->allowElement('code')
            ->allowElement('em')
            ->allowElement('h1')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('h5')
            ->allowElement('h6')
            ->allowElement('hr')
            ->allowElement('li')
            ->allowElement('ol')
            ->allowElement('p')
            ->allowElement('pre')
            ->allowElement('s')
            ->allowElement('strong')
            ->allowElement('sub')
            ->allowElement('sup')
            ->allowElement('u')
            ->allowElement('ul')
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks();

        return new HtmlString((new HtmlSanitizer($config))->sanitize($html ?? ''));
    }
}
