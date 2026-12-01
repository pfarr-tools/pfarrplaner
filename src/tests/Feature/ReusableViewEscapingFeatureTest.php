<?php

namespace Tests\Feature;

use Illuminate\Support\Fluent;
use Tests\TestCase;

/**
 * Tests escaping of plain text in reusable Blade views.
 */
class ReusableViewEscapingFeatureTest extends TestCase
{
    /**
     * Ensure breadcrumb titles and collapse identifiers cannot inject HTML attributes.
     */
    public function test_breadcrumb_titles_and_collapse_ids_are_escaped(): void
    {
        $payload = '" onmouseover="alert(1)';
        $breadcrumbs = [new Fluent(['url' => '/home', 'title' => '<img src=x onerror=alert(1)>'])];

        $breadcrumbHtml = view('components.ui.breadcrumbs', compact('breadcrumbs'))->render();
        $cardHtml = view('components.ui.card', [
            'collapseId' => $payload,
            'cardHeader' => 'Header',
            'slot' => 'Body',
        ])->render();

        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $breadcrumbHtml);
        self::assertStringNotContainsString('<img', $breadcrumbHtml);
        self::assertStringContainsString('href="#&quot; onmouseover=&quot;alert(1)"', $cardHtml);
        self::assertStringNotContainsString('href="#" onmouseover=', $cardHtml);
    }
}
