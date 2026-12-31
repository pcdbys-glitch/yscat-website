<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/includes/file-store.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=900');
$catalog = yscat_store_get('movie_catalog', []);
$excluded = yscat_store_get('movie_exclusions', []);
if (!is_array($catalog)) $catalog = [];
if (!is_array($excluded)) $excluded = [];
$entries = [
    ['url'=>'https://yscat.cc/','image'=>'','title'=>'影视猫'],
    ['url'=>'https://yscat.cc/library.php','image'=>'','title'=>'影视片库']
];
$seenIds = [];
$seenTitles = [];
foreach ($catalog as $id => $item) {
    $id = (string)$id;
    if (!preg_match('/^[1-9][0-9]{0,15}$/D', $id) || !is_array($item) || isset($excluded[$id])) continue;
    $title = trim((string)($item['title'] ?? ''));
    if ((string)($item['id'] ?? '') !== $id || $title === '' || isset($seenIds[$id])) continue;
    $normalized = mb_strtolower($title, 'UTF-8');
    $normalized = preg_replace('/[\\s\\p{P}\\p{S}]+/u', '', $normalized) ?? $normalized;
    if ($normalized === '' || isset($seenTitles[$normalized])) continue;
    $seenIds[$id] = true;
    $seenTitles[$normalized] = true;
    $image = '';
    $candidate = $item['pic'] ?? '';
    if (is_string($candidate)) {
        $parts = parse_url(trim($candidate));
        if (is_array($parts) && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) $image = trim($candidate);
    }
    $entries[] = ['url'=>'https://yscat.cc/detail/' . rawurlencode($id) . '.html','image'=>$image,'title'=>$title];
    if (count($entries) >= 50000) break;
}
$xml = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};
$detailCount = max(0, count($entries) - 2);
$totalLibraryPages = (int)ceil($detailCount / 40);
for ($page = 2; $page <= $totalLibraryPages; $page++) {
    $entries[] = ['url'=>'https://yscat.cc/library.php?page=' . $page,'image'=>'','title'=>'影视片库第' . $page . '页'];
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($entries as $entry) {
    echo "  <url>\n";
    echo '    <loc>' . $xml($entry['url']) . "</loc>\n";
    if ($entry['image'] !== '') {
        echo "    <image:image><image:loc>" . $xml($entry['image']) . "</image:loc><image:title>" . $xml($entry['title']) . "</image:title></image:image>\n";
    }
    echo "  </url>\n";
}
echo '</urlset>';
