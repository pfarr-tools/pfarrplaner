<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Tests escaping of flash and validation messages in HTML views.
 */
class FlashMessageEscapingFeatureTest extends TestCase
{
    /**
     * Ensure flash and validation messages are rendered as text, not markup.
     */
    public function test_flash_and_validation_messages_escape_html_markup(): void
    {
        $payload = '<script>alert(1)</script>';
        Session::flash('success', $payload);
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['name' => [$payload]]));

        $flashHtml = view('components.flashmessage', ['errors' => $errors])->render();
        $validationHtml = view('partials.form.validation', [
            'errors' => $errors,
            'name' => 'name',
        ])->render();

        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $flashHtml);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $validationHtml);
        self::assertStringNotContainsString('<script>', $flashHtml);
        self::assertStringNotContainsString('<script>', $validationHtml);
    }
}
