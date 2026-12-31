<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/includes/file-store.php';
require_once __DIR__ . '/admin/includes/home-settings.php';
require_once __DIR__ . '/admin/includes/movie-stats.php';
$home = yscat_home_settings();
$catalog = yscat_store_get('movie_catalog', []);
$clicks = yscat_store_get('movie_clicks', []);
$excluded = yscat_movie_exclusions();
if (!is_array($catalog)) $catalog = [];
if (!is_array($clicks)) $clicks = [];
$esc = static function ($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$image = static function ($v): string {
  if (!is_string($v) || trim($v) === '') return '';
  $p = parse_url(trim($v));
  return is_array($p) && in_array(strtolower((string)($p['scheme'] ?? '')), ['http','https'], true) && !empty($p['host']) && !isset($p['user']) && !isset($p['pass']) ? trim($v) : '';
};
$unique = static function (array $records) use ($excluded): array {
  $out=[]; $ids=[]; $titles=[];
  foreach ($records as $key=>$item) {
    $id=(string)$key;
    if (!preg_match('/^[1-9][0-9]{0,15}$/D',$id) || isset($excluded[$id]) || !is_array($item) || (string)($item['id'] ?? '') !== $id || isset($ids[$id])) continue;
    $name=trim((string)($item['title'] ?? ''));
    if ($name==='') continue;
    $norm=mb_strtolower($name,'UTF-8');
    $norm=preg_replace('/[\s\p{P}\p{S}]+/u','',$norm) ?? $norm;
    if ($norm==='' || isset($titles[$norm])) continue;
    $ids[$id]=true; $titles[$norm]=true; $item['id']=$id; $out[]=$item;
  }
  return $out;
};
$recommendItems=[];
if ($home['recommendEnabled']) {
  $recommendItems=$unique($catalog);
  if (count($recommendItems)>1) shuffle($recommendItems);
  $recommendItems=array_slice($recommendItems,0,$home['recommendCount']);
}
$hotItems=[];
if ($home['hotEnabled']) {
  $ranked=[]; $now=time();
  foreach ($clicks as $id=>$entry) {
    $id=(string)$id;
    if (isset($excluded[$id]) || !isset($catalog[$id]) || !is_array($entry) || !is_array($catalog[$id])) continue;
    $w=yscat_click_window($entry,$now);
    if ($w['count']>0) $ranked[$id]=['count'=>$w['count'],'last_at'=>$w['last_at']];
  }
  uksort($ranked, static function ($x,$y) use ($ranked) {
    $cmp=$ranked[$y]['count'] <=> $ranked[$x]['count'];
    return $cmp ?: ($ranked[$y]['last_at'] <=> $ranked[$x]['last_at']);
  });
  $rankedRecords=[];
  foreach ($ranked as $id=>$stat) { $item=$catalog[$id]; $item['id']=(string)$id; $rankedRecords[$id]=$item; }
  $hotItems=array_slice($unique($rankedRecords),0,$home['hotCount']);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />

  <!-- 基础 SEO -->
  <title>影视猫 | 全球精品视听内容聚合平台</title>
  <meta name="description" content="影视猫聚合全网影视内容，涵盖最新电影、热门电视剧、综艺、动漫及短剧，提供影视搜索、热播排行、影片详情与相关推荐，支持手机、电脑、平板多终端访问，快速发现感兴趣的影视作品。" />
  <meta name="keywords" content="影视猫,影视导航,影视搜索,电影,电视剧,动漫,综艺,短剧,热播排行,影片推荐" />
  <meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1" />
  <meta name="author" content="影视猫" />
  <meta name="theme-color" content="#0a0c11" />

  <!-- 正式域名 canonical（上线后替换为实际部署域名） -->
  <link rel="canonical" href="https://yscat.cc/" />

  <!-- Open Graph（社交分享 & 爬虫识别） -->
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="影视猫" />
  <meta property="og:title" content="影视猫 | 全球精品视听内容聚合平台" />
  <meta property="og:description" content="影视猫聚合全网影视内容，涵盖最新电影、热门电视剧、综艺、动漫及短剧，提供影视搜索、热播排行、影片详情与相关推荐，支持手机、电脑、平板多终端访问，快速发现感兴趣的影视作品。" />
  <meta property="og:url" content="https://yscat.cc/" />
  <meta property="og:locale" content="zh_CN" />
  <meta property="og:image" content="https://yscat.cc/assets/img/yscat-logo.svg" />
  <meta property="og:image:alt" content="影视猫网站标识" />
  <meta name="twitter:title" content="影视猫 | 全球精品视听内容聚合平台" />
  <meta name="twitter:description" content="影视猫聚合全网影视内容，涵盖最新电影、热门电视剧、综艺、动漫及短剧，提供影视搜索、热播排行、影片详情与相关推荐，支持手机、电脑、平板多终端访问，快速发现感兴趣的影视作品。" />
  <meta name="twitter:card" content="summary_large_image" />

  <link rel="stylesheet" href="assets/css/style.css?v=0.1.75" />
  <link rel="stylesheet" href="assets/css/search-animation.css?v=0.1.60" />

  <!-- 结构化数据：站点 + 站点内搜索动作 -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "Organization",
        "@id": "https://yscat.cc/#organization",
        "name": "影视猫",
        "url": "https://yscat.cc/",
        "logo": {
          "@type": "ImageObject",
          "url": "https://yscat.cc/assets/img/yscat-logo.svg"
        }
      },
      {
        "@type": "WebSite",
        "@id": "https://yscat.cc/#website",
        "name": "影视猫",
        "url": "https://yscat.cc/",
        "description": "电视剧、电影、动漫、短剧与综艺内容导航和影片搜索。",
        "publisher": {"@id": "https://yscat.cc/#organization"},
        "inLanguage": "zh-CN"
      },
      {
        "@type": "WebPage",
        "@id": "https://yscat.cc/#webpage",
        "url": "https://yscat.cc/",
        "name": "影视猫 - 电视剧、电影、动漫与短剧内容导航",
        "isPartOf": {"@id": "https://yscat.cc/#website"},
        "about": {"@id": "https://yscat.cc/#organization"},
        "inLanguage": "zh-CN"
      }
    ]
  }
  </script>
  <link rel="icon" type="image/svg+xml" href="assets/img/yscat-logo.svg" />
  <link rel="apple-touch-icon" href="assets/img/yscat-logo.svg" />
</head>
<body>

  <!-- ========== 模块 1：头部导航 ========== -->
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/">
        <img class="brand-logo" src="assets/img/yscat-logo.svg" alt="" width="38" height="38" /> 影视猫
      </a>
      <nav class="main-nav" aria-label="主导航">
        <a href="https://ysmao.cc/vodtype/2.html">电视剧</a>
        <a href="https://ysmao.cc/vodtype/1.html">电影</a>
        <a href="https://ysmao.cc/vodtype/4.html">动漫</a>
        <a href="https://ysmao.cc/vodtype/29.html">短剧</a>
        <a href="https://ysmao.cc/vodtype/3.html">综艺</a>
        <a href="library.php">影视片库</a>
      </nav>
    </div>
  </header>

  <main>
    <!-- ========== 模块 2：Hero 主视觉 ========== -->
    <section class="hero">
      <div class="hero-bg" aria-hidden="true">
        <div class="glow glow--red"></div>
      </div>
      <div class="container hero-inner">
        <h1 class="hero-title">海量影视资源，<span class="hero-title-accent">一网打尽</span></h1>
        <p class="hero-sub">最新最热的电视剧、电影、动漫、短剧、综艺，尽在影视猫</p>

        <!-- 首页原地搜索 -->
        <form class="search-box search-box--hero" id="hero-search" action="search.html" method="get">
          <svg class="search-icon" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="currentColor" d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12z"/>
          </svg>
          <input type="text" id="hero-search-input" aria-label="搜索剧名" name="q" placeholder="输入剧名搜索" autocomplete="off" maxlength="30" />
          <button type="submit" class="search-btn">搜索</button>
        </form>
      </div>
    </section>



    <!-- ========== 热播：按全站影片点击热度排序 ========== -->
    <section class="container section" id="hot-section"<?= $hotItems ? '' : ' style="display:none;"' ?>>
      <div class="section-head">
        <h2 class="section-title">热播排行</h2>
      </div>
      <div class="row-scroll" id="hot-posters">
<?php foreach ($hotItems as $item): $name=trim((string)($item['title'] ?? '')); $pic=$image($item['pic'] ?? ''); ?>
<a class="poster-card" href="/detail.php?id=<?= rawurlencode((string)$item['id']) ?>" data-id="<?= $esc($item['id']) ?>" data-server-detail="1" title="<?= $esc($name) ?>">
<div class="poster-thumb"><?php if ($pic!==''): ?><img src="<?= $esc($pic) ?>" alt="<?= $esc($name) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" /><?php else: ?><span class="thumb-placeholder">暂无海报</span><?php endif; ?></div>
<div class="poster-info"><div class="title"><?= $esc($name) ?></div><div class="meta"><?= $esc($item['cast'] ?? '') ?></div></div>
</a>
<?php endforeach; ?>
</div>
    </section>

    <!-- ========== 猜你喜欢：从已验证影片目录随机推荐 ========== -->
    <section class="container section" id="recommend-section"<?= $recommendItems ? '' : ' hidden' ?>>
      <div class="section-head recommend-head">
        <h2 class="section-title">猜你喜欢</h2>
        <button type="button" class="recommend-refresh" id="recommend-refresh">换一批</button>
      </div>
      <div class="recommend-grid" id="guess-words">
<?php foreach ($recommendItems as $item): $name=trim((string)($item['title'] ?? '')); $pic=$image($item['pic'] ?? ''); ?>
<a class="recommend-card" href="/detail.php?id=<?= rawurlencode((string)$item['id']) ?>" data-id="<?= $esc($item['id']) ?>" data-server-detail="1" title="<?= $esc($name) ?>">
<div class="recommend-poster"><?php if ($pic!==''): ?><img src="<?= $esc($pic) ?>" alt="<?= $esc($name) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" /><?php else: ?><span class="thumb-placeholder">暂无海报</span><?php endif; ?></div>
<div class="recommend-info"><div class="recommend-title"><?= $esc($name) ?></div></div>
</a>
<?php endforeach; ?>
</div>
    </section>

    <section class="container section seo-intro" aria-labelledby="seo-intro-title">
      <div class="section-head"><h2 class="section-title" id="seo-intro-title">发现更多影视内容</h2></div>
      <p>影视猫汇集电视剧、电影、动漫、短剧与综艺的内容入口，提供影片名称搜索、海报预览和作品详情。你可以从分类入口浏览内容，也可以在 <a href="library.php">影视片库</a> 中查看本站已整理的影片资料。</p>
    </section>

    <!-- ========== 模块 6：分类入口卡片（静态可抓取内链） ========== -->
    <section class="container section" aria-label="内容分类">
      <div class="section-head">
        <h2 class="section-title">内容分类</h2>
      </div>
      <div class="category-grid" id="category-list">
        <a class="category-card" href="https://ysmao.cc/vodtype/2.html" style="--cat:#e50914">
          <span class="cat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="12" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
          </span>
          <span class="cat-body">
            <span class="cat-title">电视剧</span>
            <span class="cat-desc">国产 · 港台 · 日韩 · 欧美</span>
          </span>
        </a>
        <a class="category-card" href="https://ysmao.cc/vodtype/1.html" style="--cat:#ff7a1a">
          <span class="cat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 4v16M17 4v16M3 9h4M3 15h4M17 9h4M17 15h4"/></svg>
          </span>
          <span class="cat-body">
            <span class="cat-title">电影</span>
            <span class="cat-desc">动作 · 喜剧 · 爱情 · 科幻 · 恐怖</span>
          </span>
        </a>
        <a class="category-card" href="https://ysmao.cc/vodtype/4.html" style="--cat:#5b8cff">
          <span class="cat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M8.5 10.5h.01M15.5 10.5h.01M9 14.5c1.8 1.2 4.2 1.2 6 0"/></svg>
          </span>
          <span class="cat-body">
            <span class="cat-title">动漫</span>
            <span class="cat-desc">大陆 · 日韩 · 欧美</span>
          </span>
        </a>
        <a class="category-card" href="https://ysmao.cc/vodtype/29.html" style="--cat:#c05cff">
          <span class="cat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="3" width="8" height="18" rx="2"/><path d="M11 18h2"/></svg>
          </span>
          <span class="cat-body">
            <span class="cat-title">精品短剧</span>
            <span class="cat-desc">微短剧 · 竖屏 · 快节奏</span>
          </span>
        </a>
        <a class="category-card" href="https://ysmao.cc/vodtype/3.html" style="--cat:#22c1a3">
          <span class="cat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/></svg>
          </span>
          <span class="cat-body">
            <span class="cat-title">综艺</span>
            <span class="cat-desc">内地 · 日韩 · 港台 · 欧美</span>
          </span>
        </a>
      </div>
    </section>
  </main>

  <!-- ========== 模块 7：页脚 ========== -->
  <footer class="site-footer">
    <div class="container">影视猫 · 影视内容聚合入口 · <a href="library.php">浏览影视片库</a> · 本站提供搜索与分类导航，详情与播放跳转至对应内容站点</div>
  </footer>

  <script src="assets/js/search-animation.js?v=0.1.60"></script>
  <script src="assets/js/app.js?v=0.1.91"></script>
  <script type="module" src="assets/js/public-config.js"></script>
</body>
</html>
