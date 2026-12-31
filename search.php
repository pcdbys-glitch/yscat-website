<?php
declare(strict_types=1);
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(0, '/; samesite=Strict', '', $secure, true);
session_start();
$key = $_GET['result'] ?? '';
$entry = is_string($key) && preg_match('/^[a-f0-9]{48}$/D', $key) ? ($_SESSION['search_handoffs'][$key] ?? null) : null;
if (!is_array($entry) || (int)($entry['time'] ?? 0) < time() - 600) $entry = null;
session_write_close();
$items = $entry['items'] ?? [];
$keyword = $entry['keyword'] ?? '';
function searchEsc($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function searchImage($v): string {
    if (!is_string($v)) return '';
    $p = parse_url($v);
    if (!is_array($p) || !in_array(strtolower($p['scheme'] ?? ''), ['http','https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return '';
    if (strtolower($p['scheme']) === 'http' && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return '';
    return $v;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>搜索 - 影视猫</title>
  <meta name="description" content="按剧名搜索影视猫站内电视剧、电影、动漫、短剧与综艺。" />
  <meta name="robots" content="noindex,follow" />
  <link rel="canonical" href="https://yscat.cc/search.php" />
  <link rel="stylesheet" href="assets/css/style.css?v=0.1.75" />
  <link rel="stylesheet" href="assets/css/search-animation.css?v=0.1.60" />
  <link rel="icon" type="image/svg+xml" href="assets/img/yscat-logo.svg" />
  <link rel="apple-touch-icon" href="assets/img/yscat-logo.svg" />
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/">
        <img class="brand-logo" src="assets/img/yscat-logo.svg" alt="" width="38" height="38" /> 影视猫
      </a>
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

  <main class="container section search-page">
    <section class="search-page-intro" aria-labelledby="search-page-title">
      <div class="search-page-kicker">DISCOVER YOUR NEXT STORY</div>
      <h1 class="search-page-title" id="search-page-title">探索更多<span>精彩</span></h1>
      <p class="search-page-subtitle">搜索电影、剧集、动漫与综艺，发现下一部想看的作品</p>
    </section>
    <form class="search-box search-box--hero search-box--page" id="search-form" action="search.php" method="get">
      <svg class="search-icon" viewBox="0 0 24 24" aria-hidden="true">
        <path fill="currentColor" d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12z"/>
      </svg>
      <input type="text" id="search-input" name="q" aria-label="搜索剧名" placeholder="输入剧名搜索" autocomplete="off" maxlength="30" value="<?= searchEsc($keyword) ?>" />
      <button type="submit" class="search-btn">搜索</button>
    </form>

    <div class="search-msg" id="search-msg" role="alert"></div>
    <div class="result-count" id="result-count" aria-live="polite"><?= $entry ? searchEsc("“{$keyword}” 的搜索结果（" . count($items) . " 条）") : "" ?></div>
    <div class="search-results-grid" id="result-grid">
      <?php foreach ($items as $item): if (!is_array($item)) continue; $pic = searchImage($item['pic'] ?? ''); ?>
      <a class="poster-card" href="/detail.php?id=<?= rawurlencode((string)($item['id'] ?? '')) ?>" data-id="<?= searchEsc($item['id'] ?? '') ?>">
        <div class="poster-thumb">
          <?php if ($pic !== ''): ?><img src="<?= searchEsc($pic) ?>" alt="<?= searchEsc($item['title'] ?? '') ?>" decoding="async" referrerpolicy="no-referrer" />
          <?php else: ?><span class="thumb-placeholder">暂无海报</span><?php endif; ?>

        </div>
        <div class="poster-info"><div class="title"><?= searchEsc($item['title'] ?? '') ?></div><div class="meta"><?= searchEsc($item['cast'] ?? '') ?></div></div>
      </a>
      <?php endforeach; ?>
    </div>

    <div class="empty-state" id="empty-state" <?= $entry && !$items ? "" : 'style="display:none;"' ?>>
      <div class="empty-icon">🎬</div>
      <div id="empty-text">没有找到相关内容，换个剧名试试</div>
    </div>
  </main>

  <footer class="site-footer">
    <div class="container">影视猫 · 影视内容聚合入口 · <a href="library.php">浏览影视片库</a> · 本站提供搜索与分类导航，详情与播放跳转至对应内容站点</div>
  </footer>

  <script src="assets/js/search-animation.js?v=0.1.60"></script>
  <script src="assets/js/app.js?v=0.1.90"></script>
  <script type="module" src="assets/js/public-config.js"></script>
</body>
</html>
