<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit\Tools;

use App\Tools\SafeRemoteFileFetcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Verify that remote file fetching rejects URLs that could target unsafe destinations. */
class SafeRemoteFileFetcherUnitTest extends TestCase
{
    /**
     * Reject URLs whose scheme or host cannot be used for a public HTTP(S) request.
     *
     * @param  string  $url  URL to validate.
     * @param  string|null  $message  Expected validation error, when the URL reaches a specific validation rule.
     */
    #[DataProvider('unsafeUrls')]
    public function test_rejects_unsafe_urls(string $url, ?string $message): void
    {
        $this->expectException(RuntimeException::class);
        if ($message !== null) {
            $this->expectExceptionMessage($message);
        }

        SafeRemoteFileFetcher::fetch($url);
    }

    /**
     * Provide malformed, credential-bearing, private and reserved URLs without any external hostnames.
     *
     * @return array<string, array{string, string|null}> URLs and their expected validation errors.
     */
    public static function unsafeUrls(): array
    {
        return [
            'malformed URL' => ['http://[', null],
            'unsupported scheme' => ['ftp://127.0.0.1/file', 'Es sind nur http- und https-URLs erlaubt.'],
            'missing host' => ['https:///file', null],
            'embedded username' => ['https://user@example.com/file', 'Zugangsdaten in URLs sind nicht erlaubt.'],
            'embedded password' => ['https://:password@example.com/file', 'Zugangsdaten in URLs sind nicht erlaubt.'],
            'loopback address' => ['http://127.0.0.1/file', 'Private oder reservierte Adressen sind nicht erlaubt.'],
            'integer loopback address' => ['http://2130706433/file', 'Private oder reservierte Adressen sind nicht erlaubt.'],
            'private network address' => ['http://192.168.1.10/file', 'Private oder reservierte Adressen sind nicht erlaubt.'],
            'link-local metadata address' => ['http://169.254.169.254/latest/meta-data/', 'Private oder reservierte Adressen sind nicht erlaubt.'],
            'unspecified address' => ['http://0.0.0.0/file', 'Private oder reservierte Adressen sind nicht erlaubt.'],
        ];
    }
}
