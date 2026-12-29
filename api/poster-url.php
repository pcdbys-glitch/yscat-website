<?php
declare(strict_types=1);

/** Resolve provider poster paths against the provider site, never the frontend site. */
function yscat_poster_url($value, string $endpoint): string {
    if (!is_string($value)) return '';
    $value = trim($value);
    if ($value === '' || strlen($value) > 2000 || preg_match('/[\x00-\x20\x7f]/', $value)) return '';
    $base = parse_url($endpoint);
    if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) return '';
    $scheme = strtolower((string)$base['scheme']);
    $host = strtolower((string)$base['host']);
    $authority = $host . (isset($base['port']) ? ':' . (int)$base['port'] : '');
    if (strpos($value, '//') === 0) $value = $scheme . ':' . $value;
    elseif (strpos($value, '/') === 0) $value = $scheme . '://' . $authority . $value;
    elseif (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) $value = $scheme . '://' . $authority . '/' . $value;
    $parts = parse_url($value);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    $imageScheme = strtolower((string)$parts['scheme']);
    if ($imageScheme !== 'http' && $imageScheme !== 'https') return '';
    if ($imageScheme === 'http' && $scheme === 'https' && strtolower((string)$parts['host']) === $host && !isset($parts['port'])) {
        $value = 'https:' . substr($value, 5);
    }
    return $value;
}
