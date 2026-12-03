<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validates URLs before they are used as link targets or redirects.
 *
 * Only explicit, absolute http(s) URLs are accepted by default. Relative
 * references, scheme-relative URLs and executable schemes such as javascript:,
 * data: or vbscript: are rejected. The class doubles as a Laravel validation
 * rule so the same check is applied when URLs are stored and when they are
 * rendered.
 */
class SafeUrl implements ValidationRule
{
    /** @var list<string> Schemes allowed for ordinary link targets. */
    public const DEFAULT_SCHEMES = ['http', 'https'];

    /**
     * Check whether a URL may be used as a link target.
     *
     * Control characters, spaces and backslashes are rejected because browsers
     * and proxies may interpret them differently than PHP's URL parser. For
     * http(s) URLs an explicit host is required, so constructs such as
     * "http:javascript:alert(1)" cannot pass as a URL.
     *
     * @param  string|null  $url  Candidate URL from user input or stored data.
     * @param  list<string>  $allowedSchemes  Permitted schemes in lowercase.
     * @return bool True when the URL is safe to render as a link target.
     */
    public static function isAllowed(?string $url, array $allowedSchemes = self::DEFAULT_SCHEMES): bool
    {
        if ($url === null || $url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, array_map(strtolower(...), $allowedSchemes), true)) {
            return false;
        }

        if (in_array($scheme, ['http', 'https'], true)) {
            return isset($parts['host']) && $parts['host'] !== '';
        }

        return true;
    }

    /**
     * Return the URL unchanged when it is safe, and null otherwise.
     *
     * Use this at output boundaries so previously stored values are filtered
     * even if they were saved before the validation rule existed.
     *
     * @param  string|null  $url  Candidate URL from user input or stored data.
     * @param  list<string>  $allowedSchemes  Permitted schemes in lowercase.
     * @return string|null Safe URL or null for a rejected value.
     */
    public static function sanitize(?string $url, array $allowedSchemes = self::DEFAULT_SCHEMES): ?string
    {
        if ($url === null) {
            return null;
        }

        return self::isAllowed($url, $allowedSchemes) ? $url : null;
    }

    /**
     * Run the validation rule for a single attribute.
     *
     * Empty values are handled by the surrounding "nullable|string" rules.
     *
     * @param  string  $attribute  Name of the validated attribute.
     * @param  mixed  $value  Submitted value.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback for validation errors.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! self::isAllowed(is_string($value) ? $value : null)) {
            $fail($this->message());
        }
    }

    /**
     * Return the validation error message for a rejected URL.
     *
     * @return string German validation error message.
     */
    public function message(): string
    {
        return 'Die URL muss mit http:// oder https:// beginnen.';
    }
}
