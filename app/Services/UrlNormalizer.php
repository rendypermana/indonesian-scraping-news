<?php

namespace App\Services;

use InvalidArgumentException;

class UrlNormalizer
{
    private const STRIP_QUERY_PARAMS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'ref', 'source', 'tag_from', '_ga', '_gl', 'fbclid', 'gclid'
    ];

    /**
     * Normalizes a URL: cleans tracking parameters, normalizes scheme & host.
     */
    public function normalize(string $url): string
    {
        $url = trim($url);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException("URL tidak valid: {$url}");
        }

        $parsed = parse_url($url);
        $scheme = strtolower($parsed['scheme'] ?? 'https');
        $host = strtolower($parsed['host'] ?? '');
        $path = $parsed['path'] ?? '/';

        // Remove trailing slash if length > 1
        if (strlen($path) > 1 && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        $query = '';
        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
            foreach (self::STRIP_QUERY_PARAMS as $stripKey) {
                unset($queryParams[$stripKey]);
            }
            if (!empty($queryParams)) {
                ksort($queryParams);
                $query = '?' . http_build_query($queryParams);
            }
        }

        return "{$scheme}://{$host}{$path}{$query}";
    }

    /**
     * Generates a sha256 hash for the normalized URL.
     */
    public function hash(string $normalizedUrl): string
    {
        return hash('sha256', $normalizedUrl);
    }

    /**
     * Detects a supported source. Throws if the host is not whitelisted.
     */
    public function detectSource(string $url): string
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');

        if ($host === 'detik.com' || str_ends_with($host, '.detik.com')) {
            return 'detik';
        }

        if ($host === 'kumparan.com' || str_ends_with($host, '.kumparan.com')) {
            return 'kumparan';
        }

        if ($host === 'merdeka.com' || str_ends_with($host, '.merdeka.com')) {
            return 'merdeka';
        }

        if ($host === 'mediaindonesia.com' || str_ends_with($host, '.mediaindonesia.com')) {
            return 'mediaindonesia';
        }

        throw new InvalidArgumentException("Host '{$host}' bukan domain yang didukung (detik.com, kumparan.com, merdeka.com, atau mediaindonesia.com).");
    }

    /**
     * Detects whether URL is an article or a listing.
     */
    public function detectType(string $url, string $source): string
    {
        $path = strtolower(parse_url($url, PHP_URL_PATH) ?? '/');

        if ($source === 'detik') {
            // Detik articles always follow /d-{id}/slug or similar article ID pattern
            if (preg_match('#/d-\d+(/|$)#', $path)) {
                return 'article';
            }
            // Common detik listing paths
            if (
                str_contains($path, '/indeks') ||
                str_contains($path, '/tag/') ||
                str_contains($path, '/kategori') ||
                str_contains($path, '/berita') && !preg_match('#/d-\d+#', $path) ||
                $path === '' || $path === '/'
            ) {
                return 'listing';
            }
            return 'article';
        }

        if ($source === 'kumparan') {
            // Kumparan listing indicators
            if (
                str_contains($path, '/topic/') ||
                str_contains($path, '/trending') ||
                str_contains($path, '/tag/') ||
                str_contains($path, '/channel/') ||
                str_contains($path, '/channels/') ||
                str_contains($path, '/kategori/') ||
                $path === '' || $path === '/'
            ) {
                return 'listing';
            }
            return 'article';
        }

        if ($source === 'merdeka') {
            return preg_match('#/[^/]+/read/\d+/[^/]+#', $path) ? 'article' : 'listing';
        }

        if ($source === 'mediaindonesia') {
            return preg_match('#/[^/]+/\d+/[^/]+#', $path) ? 'article' : 'listing';
        }

        return 'article';
    }
}
