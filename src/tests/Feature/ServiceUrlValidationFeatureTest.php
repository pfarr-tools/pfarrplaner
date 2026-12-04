<?php

namespace Tests\Feature;

use App\Http\Requests\ServiceRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checks that stored service URL fields enforce the central scheme validation.
 */
class ServiceUrlValidationFeatureTest extends TestCase
{
    /**
     * Ensure executable schemes are rejected for every URL field of a service.
     *
     * @param  string  $field  Name of the validated URL field.
     */
    #[DataProvider('urlFields')]
    public function test_unsafe_url_is_rejected(string $field): void
    {
        $validator = Validator::make(
            [$field => 'javascript:alert(1)'],
            [$field => $this->rules()[$field]]
        );

        self::assertTrue($validator->fails());
        self::assertArrayHasKey($field, $validator->errors()->toArray());
    }

    /**
     * Ensure ordinary https URLs remain valid for every URL field of a service.
     *
     * @param  string  $field  Name of the validated URL field.
     */
    #[DataProvider('urlFields')]
    public function test_https_url_is_accepted(string $field): void
    {
        $validator = Validator::make(
            [$field => 'https://example.org/link'],
            [$field => $this->rules()[$field]]
        );

        self::assertFalse($validator->fails());
    }

    /**
     * Return the validated URL rules of a service request.
     *
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return (new ServiceRequest)->rules();
    }

    /**
     * Provide all service URL fields that are rendered as links.
     *
     * @return array<string, array{string}>
     */
    public static function urlFields(): array
    {
        return [
            'youtube_url' => ['youtube_url'],
            'cc_streaming_url' => ['cc_streaming_url'],
            'offerings_url' => ['offerings_url'],
            'meeting_url' => ['meeting_url'],
            'recording_url' => ['recording_url'],
            'external_url' => ['external_url'],
        ];
    }
}
