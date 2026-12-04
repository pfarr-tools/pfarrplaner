<?php

namespace Tests\Feature;

use App\Liturgy\ItemHelpers\ReadingItemHelper;
use App\Models\Liturgy\Item;
use Tests\TestCase;

/**
 * Tests escaping of plain text inserted into reading HTML.
 */
class ReadingItemHelperEscapingFeatureTest extends TestCase
{
    /**
     * Ensure user-authored reading text is escaped before it is returned as HTML.
     */
    public function test_custom_reading_text_cannot_inject_html(): void
    {
        $item = new Item;
        $item->data = [
            'reference' => '[Eigener Text]',
            'customText' => "<script>alert(1)</script>Eigener Text\nZweite Zeile",
        ];
        $helper = new ReadingItemHelper($item);

        $html = $helper->getHtml();

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('<br />', $html);
    }
}
