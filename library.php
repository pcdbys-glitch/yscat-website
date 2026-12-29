<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/includes/file-store.php';

$catalog = yscat_store_get('movie_catalog', []);
$excluded = yscat_store_get('movie_exclusions', []);
if (!is_array($catalog)) $catalog = [];
if (!is_array($excluded)) $excluded = [];
$items = [];
$seenIds = [];
$seenTitles = [];
foreach (array_reverse($catalog, true) as $id => $item) {
    $id = (string)$id;
    if (!preg_match('/^[1-9][0-9]{0,15}$/D', $id) || !is_array($item) || isset($excluded[$id])) continue;
    $name = trim((string)($item['title'] ?? ''));
    if ((string)($item['id'] ?? '') !== $id || $name === '' || isset($seenIds[$id])) continue;
    $normalized = mb_strtolower($name, 'UTF-8');
    $normalized = preg_replace('/[\\s\\p{P}\\p{S}]+/u', '', $normalized) ?? $normalized;
    if ($normalized === '' || isset($seenTitles[$normalized])) continue;
    $seenIds[$id] = true;
    $seenTitles[$normalized] = true;
    $items[] = $item;
}
$total = count($items);
$perPage = 40;
$totalPages = max(1, (int)ceil($total / $perPage));
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page === false ? 1 : max(1, (int)$page);
if ($page > $totalPages) http_response_code(404);
$visible = array_slice($items, ($page - 1) * $perPage, $perPage);
$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$imageUrl = static function ($value): string {
    if (!is_string($value) || $value === '') return '';
    $parts = parse_url(trim($value));
    if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    return trim($value);
};
$title = $page === 1 ? '影视片库 - 电视剧、电影、动漫与短剧 | 影视猫' : '影视片库 - 第' . $page . '页 | 影视猫';
$description = '浏览影视猫已整理的电视剧、电影、动漫、短剧与综艺影片资料，查看作品海报、主演信息和剧情简介。';
$canonical = 'https://yscat.cc/library.php' . ($page > 1 ? '?page=' . $page : '');
$robots = $total > 0 && $page <= $totalPages ? 'index,follow,max-image-preview:large' : 'noindex,follow';
$schemaItems = [];
foreach ($visible as $index => $item) {
    $id = (string)$item['id'];
    $schemaItems[] = ['@type'=>'ListItem','position'=>(($page - 1) * $perPage) + $index + 1,'url'=>'https://yscat.cc/detail.php?id=' . rawurlencode($id),'name'=>(string)$item['title']];
}
$schema = ['@context'=>'https://schema.org','@type'=>'ItemList','name'=>'影视猫影片目录','numberOfItems'=>$total,'itemListElement'=>$schemaItems];
$schemaJson = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= $escape($title) ?></title>
  <meta name="description" content="<?= $escape($description) ?>" />
  <meta name="robots" content="<?= $robots ?>" />
  <link rel="canonical" href="<?= $escape($canonical) ?>" />
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="影视猫" />
  <meta property="og:title" content="<?= $escape($title) ?>" />
  <meta property="og:description" content="<?= $escape($description) ?>" />
  <meta property="og:url" content="<?= $escape($canonical) ?>" />
  <link rel="stylesheet" href="assets/css/style.css?v=0.1.53" />
  <link rel="icon" type="image/svg+xml" href="assets/img/yscat-logo.svg" />
  <link rel="apple-touch-icon" href="assets/img/yscat-logo.svg" />
  <script type="application/ld+json"><?= $schemaJson ?></script>
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="index.html"><img class="brand-logo" src="assets/img/yscat-logo.svg" alt="" width="38" height="38" /> 影视猫</a>
      <nav class="main-nav" aria-label="主导航">
        <a href="index.html">首页</a>
        <a href="https://ysmao.cc/vodtype/2.html">电视剧</a>
        <a href="https://ysmao.cc/vodtype/1.html">电影</a>
        <a href="https://ysmao.cc/vodtype/4.html">动漫</a>
        <a href="https://ysmao.cc/vodtype/29.html">短剧</a>
        <a href="https://ysmao.cc/vodtype/3.html">综艺</a>
        <a href="library.php">影视片库</a>
      </nav>
    </div>
  </header>
  <main class="container section library-page">
    <div class="library-intro">
      <p class="library-kicker">YSCAT · CONTENT INDEX</p>
      <h1>影视片库</h1>
      <p>这里汇总本站已整理的影视作品资料，可按影片海报和名称进入详情页，了解主演与剧情简介。</p>
      <p class="library-count">当前收录 <?= number_format($total) ?> 部作品</p>
    </div>
    <?php if ($visible): ?>
    <div class="search-results-grid library-grid">
      <?php foreach ($visible as $item): $pic = $imageUrl($item['pic'] ?? ''); $id = (string)$item['id']; $name = (string)$item['title']; ?>
      <a class="poster-card" href="detail.php?id=<?= rawurlencode($id) ?>" data-id="<?= $escape($id) ?>" data-server-detail="1" title="<?= $escape($name) ?>">
        <div class="poster-thumb">
          <?php if ($pic !== ''): ?><img src="<?= $escape($pic) ?>" alt="<?= $escape($name) ?> 海报" loading="lazy" decoding="async" referrerpolicy="no-referrer" />
          <?php else: ?><span class="thumb-placeholder">暂无海报</span><?php endif; ?>
        </div>
        <div class="poster-info"><div class="title"><?= $escape($name) ?></div><div class="meta"><?= $escape($item['cast'] ?? '') ?></div></div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="library-empty">片库资料正在积累中，请先通过首页搜索发现影片。</p>
    <?php endif; ?>
    <?php if ($totalPages > 1): ?>
    <nav class="library-pagination" aria-label="片库分页">
      <?php if ($page > 1): ?><a rel="prev" href="library.php?page=<?= $page - 1 ?>">上一页</a><?php endif; ?>
      <span>第 <?= $page ?> / <?= $totalPages ?> 页</span>
      <?php if ($page < $totalPages): ?><a rel="next" href="library.php?page=<?= $page + 1 ?>">下一页</a><?php endif; ?>
    </nav>
    <?php endif; ?>
  </main>
  <footer class="site-footer"><div class="container"><a href="index.html">返回首页</a> · 影视猫影视内容导航</div></footer>
</body>
</html>
