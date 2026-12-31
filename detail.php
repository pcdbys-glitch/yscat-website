<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/includes/file-store.php';
require_once __DIR__ . '/api/poster-url.php';

// Nginx rewrite may preserve the original request URI while PHP receives no id query parameter.
// Keep legacy ?id= links first, then recover the ID from /detail/{id}.html as a safe fallback.
$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D', $id)) {
    $requestPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (is_string($requestPath) && preg_match('#^/detail/([1-9][0-9]{0,15})[.]html$#D', $requestPath, $pathMatch)) {
        $id = $pathMatch[1];
    }
}
$validId = is_string($id) && preg_match('/^[1-9][0-9]{0,15}$/D', $id);
if (!$validId) http_response_code(404);
$catalog = yscat_store_get('movie_catalog', []);
if (!is_array($catalog)) $catalog = [];
$item = $validId && isset($catalog[$id]) && is_array($catalog[$id]) ? $catalog[$id] : null;
$excluded = yscat_store_get('movie_exclusions', []);
if (!is_array($excluded)) $excluded = [];
if ($validId && isset($excluded[$id])) { $item = null; http_response_code(410); }
$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$title = $item ? trim((string)($item['title'] ?? '')) : '';
if ($title === '') $title = '影片详情';
$pageTitle = $title . ' - 影视猫';
$description = $item ? trim(preg_replace('/\\s+/u', ' ', strip_tags((string)($item['desc'] ?? ''))) ?? '') : '';
if ($description === '') $description = $item ? $title . ' - 影视猫影片详情，查看影片简介与演职员信息。' : '影视猫影片详情页。';
$description = mb_substr($description, 0, 180, 'UTF-8');
$pic = '';
if ($item && is_string($item['pic'] ?? null)) {
    $candidate = trim($item['pic']);
    $parts = parse_url($candidate);
    if (is_array($parts) && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) $pic = $candidate;
}
$canonical = 'https://yscat.cc/detail/' . ($validId ? rawurlencode($id) . '.html' : '');
$robots = $item ? 'index,follow,max-image-preview:large,max-snippet:-1' : 'noindex,follow';
$schema = $item ? [
    '@context'=>'https://schema.org',
    '@type'=>'CreativeWork',
    'name'=>$title,
    'description'=>$description,
    'url'=>$canonical,
    'inLanguage'=>'zh-CN',
    'mainEntityOfPage'=>['@type'=>'WebPage','@id'=>$canonical],
    'isPartOf'=>['@id'=>'https://yscat.cc/#website'],
    'publisher'=>['@id'=>'https://yscat.cc/#organization']
] : null;
if ($pic !== '' && is_array($schema)) $schema['image'] = $pic;
$schemaJson = $schema ? json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '';
$breadcrumbSchema = $item ? json_encode([
    '@context'=>'https://schema.org', '@type'=>'BreadcrumbList',
    'itemListElement'=>[
        ['@type'=>'ListItem','position'=>1,'name'=>'首页','item'=>'https://yscat.cc/'],
        ['@type'=>'ListItem','position'=>2,'name'=>$title,'item'=>$canonical]
    ]
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '';
$cast = $item ? (string)($item['cast'] ?? '') : '正在获取演职员信息…';
$descText = $item ? (string)($item['desc'] ?? '') : '正在从内容源获取影片资料，请稍候…';
$detailUrl = $validId ? 'https://ysmao.cc/xq/' . rawurlencode($id) . '.html' : '#';

/*
 * Recommendations are rendered into the initial HTML response.
 * A six-hour server cache prevents the detail page from waiting on the
 * content provider on repeat visits.
 */
$relatedItems = [];
if ($validId) {
    $searchSettings = yscat_store_get('search', []);
    if (!is_array($searchSettings)) $searchSettings = [];
    $configuredEndpoint = $searchSettings['contentApi'] ?? '';
    if (!is_string($configuredEndpoint) || trim($configuredEndpoint) === '') $configuredEndpoint = getenv('YSCAT_CONTENT_API') ?: 'https://ysmao.cc/api.php/provide/vod/';
    $endpoint = trim($configuredEndpoint);
    $endpointParts = filter_var($endpoint, FILTER_VALIDATE_URL) ? parse_url($endpoint) : false;
    $endpointScheme = is_array($endpointParts) ? strtolower((string)($endpointParts['scheme'] ?? '')) : '';
    $endpointHost = is_array($endpointParts) ? strtolower((string)($endpointParts['host'] ?? '')) : '';
    $endpointValid = is_array($endpointParts)
        && ($endpointScheme === 'https' || ($endpointScheme === 'http' && in_array($endpointHost, ['127.0.0.1','localhost','::1'], true)))
        && empty($endpointParts['user']) && empty($endpointParts['pass'])
        && empty($endpointParts['query']) && empty($endpointParts['fragment']);

    if ($endpointValid) {
        $relatedKey = hash('sha256', $endpoint . '|' . $id);
        $relatedCache = yscat_store_get('related_cache', []);
        $relatedEntry = is_array($relatedCache) ? ($relatedCache[$relatedKey] ?? null) : null;
        if (is_array($relatedEntry)
            && (int)($relatedEntry['savedAt'] ?? 0) >= time() - 21600
            && is_array($relatedEntry['items'] ?? null)) {
            $relatedItems = $relatedEntry['items'];
        } else {
            $fetchRows = static function (array $params) use ($endpoint): array {
                $context = stream_context_create(['http'=>[
                    'timeout'=>4,'follow_location'=>0,'ignore_errors'=>true,
                    'header'=>"Accept: application/json\r\nConnection: close\r\n"
                ]]);
                $body = @file_get_contents($endpoint . '?' . http_build_query($params), false, $context, 0, 1048577);
                if ($body === false || strlen($body) > 1048576
                    || !preg_match('/^HTTP\/\S+ 200\b/', $http_response_header[0] ?? '')) return [];
                $payload = json_decode($body, true);
                return is_array($payload['list'] ?? null) ? $payload['list'] : [];
            };

            $typeId = (string)($item['typeId'] ?? '');
            $detailCache = yscat_store_get('detail_cache', []);
            $detailKey = hash('sha256', $endpoint . '|' . $id);
            $detailEntry = is_array($detailCache) ? ($detailCache[$detailKey] ?? []) : [];
            if (!preg_match('/^[1-9][0-9]{0,8}$/D', $typeId)) {
                $typeId = (string)($detailEntry['item']['typeId'] ?? '');
            }
            if (!preg_match('/^[1-9][0-9]{0,8}$/D', $typeId)) {
                $currentRows = $fetchRows(['ac'=>'detail','ids'=>$id]);
                $current = $currentRows[0] ?? [];
                if ((string)($current['vod_id'] ?? '') === $id) {
                    $typeId = (string)($current['type_id'] ?? '');
                }
            }

            if (preg_match('/^[1-9][0-9]{0,8}$/D', $typeId)) {
                $excluded = yscat_store_get('movie_exclusions', []);
                if (!is_array($excluded)) $excluded = [];
                $candidateIds = [];
                foreach ($fetchRows(['ac'=>'list','t'=>$typeId,'pg'=>1]) as $row) {
                    $candidateId = (string)($row['vod_id'] ?? '');
                    if (!preg_match('/^[1-9][0-9]{0,15}$/D', $candidateId)
                        || $candidateId === $id || isset($excluded[$candidateId])
                        || (string)($row['type_id'] ?? '') !== $typeId) continue;
                    $candidateIds[$candidateId] = $candidateId;
                    if (count($candidateIds) >= 12) break;
                }

                if ($candidateIds) {
                    $details = $fetchRows(['ac'=>'detail','ids'=>implode(',', $candidateIds)]);
                    $detailsById = [];
                    foreach ($details as $row) {
                        if (!is_array($row)) continue;
                        $candidateId = (string)($row['vod_id'] ?? '');
                        if (isset($candidateIds[$candidateId])) $detailsById[$candidateId] = $row;
                    }
                    foreach ($candidateIds as $candidateId) {
                        $row = $detailsById[$candidateId] ?? null;
                        if (!is_array($row) || (string)($row['vod_id'] ?? '') !== $candidateId
                            || (string)($row['type_id'] ?? $typeId) !== $typeId) continue;
                        $relatedTitle = trim(strip_tags((string)($row['vod_name'] ?? '')));
                        if ($relatedTitle === '') continue;
                        $relatedItems[] = [
                            'id'=>$candidateId,
                            'title'=>mb_substr($relatedTitle, 0, 200, 'UTF-8'),
                            'pic'=>yscat_poster_url($row['vod_pic'] ?? '', $endpoint),
                            'remarks'=>mb_substr(trim(strip_tags((string)($row['vod_remarks'] ?? ''))), 0, 100, 'UTF-8')
                        ];
                    }
                }
            }

            yscat_store_update(static function (&$state) use ($relatedKey, $relatedItems): void {
                $cache = is_array($state['related_cache'] ?? null) ? $state['related_cache'] : [];
                $now = time();
                foreach ($cache as $key => $entry) {
                    if (!is_array($entry) || (int)($entry['savedAt'] ?? 0) < $now - 86400) unset($cache[$key]);
                }
                if (count($cache) >= 300) $cache = array_slice($cache, -240, null, true);
                $cache[$relatedKey] = ['savedAt'=>$now, 'items'=>$relatedItems];
                $state['related_cache'] = $cache;
            });
        }
    }
}

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8" />
  <base href="/" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= $escape($pageTitle) ?></title>
  <meta name="description" content="<?= $escape($description) ?>" />
  <meta name="robots" content="<?= $robots ?>" />
  <link rel="canonical" href="<?= $escape($canonical) ?>" />
  <meta property="og:type" content="article" />
  <meta property="og:site_name" content="影视猫" />
  <meta property="og:title" content="<?= $escape($pageTitle) ?>" />
  <meta property="og:description" content="<?= $escape($description) ?>" />
  <?php if ($pic !== ''): ?><meta property="og:image:alt" content="<?= $escape($title) ?> 海报" /><meta name="twitter:image" content="<?= $escape($pic) ?>" /><?php endif; ?>
  <meta property="og:url" content="<?= $escape($canonical) ?>" />
  <?php if ($pic !== ''): ?><meta property="og:image" content="<?= $escape($pic) ?>" /><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?= $escape($pageTitle) ?>" />
  <meta name="twitter:description" content="<?= $escape($description) ?>" />
  <?php if ($schemaJson !== ''): ?><script type="application/ld+json"><?= $schemaJson ?></script><script type="application/ld+json"><?= $breadcrumbSchema ?></script><?php endif; ?>
  <link rel="stylesheet" href="assets/css/style.css?v=0.1.88" />
  <link rel="icon" type="image/svg+xml" href="assets/img/yscat-logo.svg" />
  <link rel="apple-touch-icon" href="assets/img/yscat-logo.svg" />
<link rel="stylesheet" href="assets/css/search-animation.css?v=0.1.60" />
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/"><img class="brand-logo" src="assets/img/yscat-logo.svg" alt="" width="38" height="38" /> 影视猫</a>
      <nav class="main-nav" aria-label="主导航">
        <a href="/">首页</a>
        <a href="https://ysmao.cc/vodtype/2.html">电视剧</a>
        <a href="https://ysmao.cc/vodtype/1.html">电影</a>
        <a href="https://ysmao.cc/vodtype/4.html">动漫</a>
        <a href="https://ysmao.cc/vodtype/29.html">短剧</a>
        <a href="https://ysmao.cc/vodtype/3.html">综艺</a>
        <a href="library.php">影视片库</a>
      </nav>
    </div>
  </header>
  <main class="detail-page">
    <div class="detail-shell" id="detail-root" data-detail-id="<?= $validId ? $escape($id) : '' ?>" data-server-rendered="<?= $item && isset($item['metadataVersion']) ? 1 : 0 ?>">
      <div class="detail-backdrop" id="detail-backdrop" aria-hidden="true"<?= $pic !== '' ? ' style="background-image:url(&quot;' . $escape($pic) . '&quot;)"' : '' ?>></div>
      <div class="container detail-content">
        <nav class="detail-breadcrumb" aria-label="当前位置"><a href="/">首页</a><span>/</span><span><?= $escape($title) ?></span></nav>
        <section class="detail-hero">
          <div class="detail-poster-wrap"><div class="detail-poster" id="detail-poster"><?php if ($pic !== ''): ?><img src="<?= $escape($pic) ?>" alt="<?= $escape($title) ?> 海报" loading="eager" fetchpriority="high" referrerpolicy="no-referrer" /><?php endif; ?></div></div>
          <div class="detail-info">
            <h1 class="detail-title" id="detail-title"><?= $escape($title) ?></h1>
            <div class="detail-facts" id="detail-facts"><?php foreach (['director'=>'导演','year'=>'年份','area'=>'地区','language'=>'语言','type'=>'类型','remarks'=>'状态','duration'=>'时长','update'=>'更新'] as $key=>$label): if (!empty($item[$key])): ?><div class="detail-fact"><span><?= $escape($label) ?></span><strong><?= $escape($item[$key]) ?></strong></div><?php endif; endforeach; ?><div class="detail-fact"><span>主演</span><strong id="detail-cast"><?= $escape($cast) ?></strong></div></div>
            <div class="detail-actions">
              <a class="detail-play-btn" id="detail-play" href="<?= $escape($detailUrl) ?>"><span aria-hidden="true">▶</span> 立即播放</a>
              <a class="detail-back-btn app-download-btn" href="api/index.php?route=app/download" rel="nofollow" aria-label="下载影视猫 APP"><span class="app-download-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M7.5 2.75h9A1.75 1.75 0 0 1 18.25 4.5v15A1.75 1.75 0 0 1 16.5 21.25h-9A1.75 1.75 0 0 1 5.75 19.5v-15A1.75 1.75 0 0 1 7.5 2.75Z" stroke="currentColor" stroke-width="1.7"/><path d="M12 7.25v7m0 0 2.6-2.6M12 14.25l-2.6-2.6M10 18h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="app-download-copy"><strong>下载 APP</strong><small>官方客户端 · 一键获取</small></span><span class="app-download-arrow" aria-hidden="true">↗</span></a>

            </div>
          </div>
        </section>
        <section class="detail-description">
          <div class="detail-section-heading"><h2>剧情简介</h2></div>
          <p class="detail-desc" id="detail-desc"><?= $escape($descText) ?></p>
          <button type="button" class="detail-expand" hidden>展开全部</button>
        </section>
        <section id="detail-related"<?= $relatedItems ? '' : ' hidden' ?>><div class="detail-section-heading"><h2>相关影片</h2></div><div id="detail-related-items" class="poster-grid"><?php foreach ($relatedItems as $related): $relatedId = (string)($related['id'] ?? ''); $relatedTitle = trim((string)($related['title'] ?? '')); $relatedPic = (string)($related['pic'] ?? ''); if (!preg_match('/^[1-9][0-9]{0,15}$/D', $relatedId) || $relatedTitle === '') continue; ?><a class="poster-card" href="/detail/<?= $escape($relatedId) ?>.html" data-id="<?= $escape($relatedId) ?>" data-server-detail="1"><div class="poster-thumb"><?php if ($relatedPic !== ''): ?><img src="<?= $escape($relatedPic) ?>" alt="<?= $escape($relatedTitle) ?>" loading="lazy" referrerpolicy="no-referrer" /><?php else: ?><span class="thumb-placeholder">海报占位</span><?php endif; ?></div><div class="poster-info"><div class="title"><?= $escape($relatedTitle) ?></div><div class="meta"><?= $escape((string)($related['remarks'] ?? '')) ?></div></div></a><?php endforeach; ?></div></section>
      </div>
    </div>
    <div class="empty-state" id="detail-empty" style="display:none;"><div class="empty-icon">🎬</div><div>未找到该内容，请返回首页重新搜索</div></div>
  </main>
  <footer class="site-footer"><div class="container">影视猫 · 影视内容聚合入口 · <a href="library.php">浏览影视片库</a> · 本站提供搜索与分类导航，详情与播放跳转至对应内容站点</div></footer>
  <script src="assets/js/search-animation.js?v=0.1.60"></script>
  <script src="assets/js/app.js?v=0.1.90"></script>
  <script type="module" src="assets/js/public-config.js?v=0.1.53"></script>
</body>
</html>
