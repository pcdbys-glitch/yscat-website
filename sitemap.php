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
$urls = ['https://yscat.cc/'];
foreach ($catalog as $id => $item) {
    $id = (string)$id;
    if (!preg_match('/^[1-9][0-9]{0,15}$/D', $id) || !is_array($item) || isset($excluded[$id])) continue;
    if ((string)($item['id'] ?? '') !== $id || trim((string)($item['title'] ?? '')) === '') continue;
    $urls[] = 'https://yscat.cc/detail.php?id=' . rawurlencode($id);
    if (count($urls) >= 50000) break;
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $url) {
    echo '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>' . "\n";
}
echo '</urlset>';
