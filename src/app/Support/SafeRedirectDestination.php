<?php

namespace App\Support;

/**
 * Validates redirect destinations against the application's configured origin.
 */
class SafeRedirectDestination
{
    /**
     * Check that a URL uses HTTPS and one of the explicitly allowed hosts.
     *
     * @param  string  $url  Candidate external URL.
     * @param  list<string>  $allowedHosts  Permitted DNS host names.
     * @return bool Whether the URL is an allowed HTTPS destination.
     */
    public static function usesAllowedHttpsHost(string $url, array $allowedHosts): bool
    {
        if (preg_match('/[\\x00-\\x20\\x7f\\\\]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && in_array(strtolower((string) ($parts['host'] ?? '')), $allowedHosts, true)
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && in_array($parts['port'] ?? 443, [443], true);
    }

    /**
     * Normalize a redirect destination, returning null when it leaves the application origin.
     *
     * @param  string  $destination  Candidate redirect URL.
     * @param  string  $applicationUrl  Configured application base URL.
     * @return string|null Safe absolute URL or null for an unsafe destination.
     */
    public static function normalize(string $destination, string $applicationUrl): ?string
    {
        if ($destination === '' || preg_match('/[\\x00-\\x20\\x7f\\\\]/', $destination) === 1) {
            return null;
        }

        if (str_starts_with($destination, '/') && ! str_starts_with($destination, '//')) {
            return rtrim($applicationUrl, '/').$destination;
        }

        $target = parse_url($destination);
        $application = parse_url($applicationUrl);
        if (! is_array($target) || ! is_array($application)
            || ! isset($target['scheme'], $target['host'], $application['scheme'], $application['host'])
            || isset($target['user']) || isset($target['pass'])) {
            return null;
        }

        $targetScheme = strtolower($target['scheme']);
        $applicationScheme = strtolower($application['scheme']);
        if ($targetScheme !== $applicationScheme || ! in_array($targetScheme, ['http', 'https'], true)) {
            return null;
        }

        $defaultPort = $targetScheme === 'https' ? 443 : 80;
        $targetPort = $target['port'] ?? $defaultPort;
        $applicationPort = $application['port'] ?? $defaultPort;
        if (strtolower($target['host']) !== strtolower($application['host']) || $targetPort !== $applicationPort) {
            return null;
        }

        return $destination;
    }
}
