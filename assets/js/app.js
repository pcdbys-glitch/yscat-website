/* ============================================================
   影视猫 yscat.cc 新站原型 - 模块数据 / 渲染 / 浏览记录
   说明：
   - 原型阶段不内置影片数据，首页封面只由用户点击记录（localStorage）填充；
   - 搜索结果由后端接口返回，前端只负责渲染 { id, title, pic, rate, cast, desc }；
   - 详情页为 yscat 自有页面，只做海报/评分/演员/简介 + 进入播放按钮，不做选集分集；
   - 搜索词不回写到 URL 历史，避免改 URL 刷关键词；
   - 页面为渐进增强：无 JS 时导航、分类链接仍可访问，利于蜘蛛收录。
   ============================================================ */

// ---------- 常量模块 ----------
const RECENT_KEY = "yscat_recent_items";
const RECENT_MAX = 10;
const MAX_KEYWORD_LEN = 30;

// 分类入口（链接保留指向 ysmao.cc）
const CATEGORIES = [
  { title: "电视剧", desc: "最新国产剧、港台剧、日韩剧、欧美剧", url: "https://ysmao.cc/vodtype/2.html" },
  { title: "电影",   desc: "动作、喜剧、爱情、科幻、恐怖全类型",   url: "https://ysmao.cc/vodtype/1.html" },
  { title: "动漫",   desc: "大陆动漫、日韩动漫、欧美动漫",         url: "https://ysmao.cc/vodtype/4.html" },
  { title: "精品短剧", desc: "热门微短剧、竖屏剧、快节奏剧情",     url: "https://ysmao.cc/vodtype/29.html" },
  { title: "综艺",   desc: "内地、日韩、港台、欧美热门综艺",       url: "https://ysmao.cc/vodtype/3.html" },
];

// 猜你喜欢词条（旧站词条，仅作入口跳转占位）
const GUESS_WORDS = [
  "陷入我们的热恋", "烟火人家", "切尔诺贝利", "利刃出鞘", "迷失",
  "xl上司", "择日飞升", "沙丘", "大梦归离", "双城之战",
  "生活大爆炸第八", "少林足球", "不擅交际的未亡人雪女与诅咒戒指", "法国空姐",
  "地雷格力高", "真探", "大哥哥你一个人吗", "马戏", "集中营", "深流",
];

// ---------- 浏览记录模块（localStorage） ----------
function loadRecent() {
  try { return JSON.parse(localStorage.getItem(RECENT_KEY)) || []; }
  catch { return []; }
}

function pushRecent(item) {
  if (!item || !item.id) return;
  const list = loadRecent().filter((it) => String(it.id) !== String(item.id));
  list.unshift(item);
  localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
}

// ---------- 工具模块 ----------
// 关键词清洗：去首尾空白、限长，避免脏字符；后续接口侧需再做一次校验与限流
function sanitizeKeyword(raw) {
  return (raw || "").trim().slice(0, MAX_KEYWORD_LEN);
}

// 自有详情页跳转：yscat 域内详情页 xq.html?id=xxx
function detailUrl(item) {
  return `xq.html?id=${item.id}`;
}

// 主站详情页：详情页“进入播放”按钮跳转目标
function mainSiteDetailUrl(item) {
  return `https://ysmao.cc/xq/${item.id}.html`;
}

// 从 URL 取查询参数
function getQueryParam(name) {
  const params = new URLSearchParams(location.search);
  return params.get(name) || "";
}

// ---------- 渲染模块 ----------
function posterCardHTML(item) {
  const pic = item.pic
    ? `<img src="${item.pic}" alt="${item.title}" loading="lazy" />`
    : `<span class="thumb-placeholder">海报占位</span>`;
  const meta = item.cast || "";
  return `
    <a class="poster-card" href="${detailUrl(item)}" data-id="${item.id}">
      <div class="poster-thumb">
        ${pic}
        <span class="badge-rate">★ ${item.rate}</span>
      </div>
      <div class="poster-info">
        <div class="title">${item.title}</div>
        <div class="meta">${meta}</div>
      </div>
    </a>`;
}

function renderPosterRow(containerId, list) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.innerHTML = list.map(posterCardHTML).join("");
  initAutoScroll(box);
}

// ---------- 横向封面墙自动滚动模块 ----------
// 匀速滚动；鼠标悬停/触摸/手动拖拽时暂停；内容不够一屏时不滚动
const AUTO_SCROLL_SPEED = 0.5; // 像素/帧
function initAutoScroll(box) {
  if (!box) return;
  let paused = false;
  let rafId = null;
  let started = false;

  function canScroll() {
    return box.scrollWidth > box.clientWidth + 4;
  }

  function step() {
    if (!paused && canScroll()) {
      box.scrollLeft += AUTO_SCROLL_SPEED;
      // 滚到右端后回到左端，循环衔接
      if (box.scrollLeft + box.clientWidth >= box.scrollWidth - 1) {
        box.scrollLeft = 0;
      }
    }
    rafId = requestAnimationFrame(step);
  }

  function start() {
    if (started) return;
    started = true;
    rafId = requestAnimationFrame(step);
  }
  function stop() {
    if (rafId) cancelAnimationFrame(rafId);
    rafId = null;
    started = false;
  }

  // 悬停暂停
  box.addEventListener("mouseenter", () => { paused = true; });
  box.addEventListener("mouseleave", () => { paused = false; });
  // 触摸滑动暂停
  box.addEventListener("touchstart", () => { paused = true; }, { passive: true });
  box.addEventListener("touchend", () => { paused = false; });
  // 手动拖拽/滚轮后短暂暂停，避免打断操作
  box.addEventListener("wheel", () => {
    paused = true;
    clearTimeout(box._wheelTimer);
    box._wheelTimer = setTimeout(() => { paused = false; }, 1200);
  }, { passive: true });

  // 内容变化或窗口尺寸变化后再判断是否需要滚动
  const resizeObserver = new ResizeObserver(() => {
    if (!canScroll()) stop();
    else start();
  });
  resizeObserver.observe(box);

  start();
  // 页面不可见时暂停，回到前台再恢复
  document.addEventListener("visibilitychange", () => {
    paused = document.hidden;
  });
}

function renderChips(containerId, words) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.innerHTML = words
    .map((w) => `<a href="https://ysmao.cc/">${w}</a>`)
    .join("");
}

function renderCategories() {
  const box = document.getElementById("category-list");
  if (!box) return;
  box.innerHTML = CATEGORIES.map(
    (c) => `
      <a class="category-card" href="${c.url}">
        <div class="cat-title">${c.title}</div>
        <div class="cat-desc">${c.desc}</div>
      </a>`
  ).join("");
}

// 委托记录点击
function bindRecentTrack(containerId) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.addEventListener("click", (e) => {
    const card = e.target.closest(".poster-card");
    if (!card) return;
    const id = card.dataset.id;
    const item = loadRecent().find((it) => String(it.id) === String(id));
    if (item) pushRecent(item);
  });
}

// ---------- 首页 ----------
function initHome() {
  renderChips("guess-words", GUESS_WORDS);
  renderCategories();

  const recent = loadRecent();
  const recentSection = document.getElementById("recent-section");
  if (recent.length && recentSection) {
    recentSection.style.display = "";
    renderPosterRow("recent-posters", recent);
  }
  bindRecentTrack("recent-posters");
}

// ---------- 搜索页 ----------
// 原型占位：接口未接入前，用空数组模拟返回；接入后替换为 fetch 调用
function fetchSearchResults(kw) {
  // TODO: 替换为后端接口请求，返回 [{ id, title, pic, rate, cast, desc }]
  // 接口侧需做：关键词校验、限流、高频刷词拦截；前端不做可信安全边界
  return Promise.resolve([]);
}

function initSearch() {
  const form = document.getElementById("search-form");
  const input = document.getElementById("search-input");
  const grid = document.getElementById("result-grid");
  const countEl = document.getElementById("result-count");
  const emptyEl = document.getElementById("empty-state");
  const emptyText = document.getElementById("empty-text");
  if (!form || !grid) return;

  let currentList = [];

  function renderResults(list, kw) {
    currentList = list;
    const has = list.length > 0;
    emptyEl.style.display = has ? "none" : "block";
    grid.innerHTML = has ? list.map(posterCardHTML).join("") : "";
    if (countEl) {
      countEl.textContent = kw
        ? `“${kw}” 的搜索结果（${list.length} 条）`
        : "";
    }
    if (emptyText) {
      emptyText.textContent = kw
        ? `没有找到与「${kw}」相关的内容，换个剧名试试`
        : "没有找到相关内容，换个剧名试试";
    }
  }

  async function doSearch(kw) {
    renderResults([], kw);
    const list = await fetchSearchResults(kw);
    renderResults(list, kw);
  }

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    const kw = sanitizeKeyword(input ? input.value : "");
    // 不回写 URL history，避免通过修改 URL 反复刷关键词
    doSearch(kw);
  });

  // 点击结果：记录整条到最近浏览，再跳自有详情页
  grid.addEventListener("click", (e) => {
    const card = e.target.closest(".poster-card");
    if (!card) return;
    const id = card.dataset.id;
    const item = currentList.find((it) => String(it.id) === String(id));
    if (item) pushRecent(item);
  });

  // 首屏不自动执行搜索（URL 不带词，避免蜘蛛/刷词进入结果页）
  renderResults([], "");
}

// ---------- 自有详情页（无选集） ----------
function initDetail() {
  const root = document.getElementById("detail-root");
  const emptyEl = document.getElementById("detail-empty");
  if (!root) return;

  const id = getQueryParam("id");
  // 原型阶段：优先用本地最近记录补全；接接口后可按 id 拉取详情
  const item = loadRecent().find((it) => String(it.id) === String(id));

  if (!id || !item) {
    root.style.display = "none";
    emptyEl.style.display = "block";
    return;
  }

  const poster = document.getElementById("detail-poster");
  poster.innerHTML = item.pic
    ? `<img src="${item.pic}" alt="${item.title}" />`
    : `<span class="thumb-placeholder">海报占位</span>`;

  document.getElementById("detail-title").textContent = item.title;
  document.getElementById("detail-rate").textContent = item.rate ? `★ ${item.rate}` : "暂无评分";
  document.getElementById("detail-cast").textContent = item.cast ? `主演：${item.cast}` : "";
  document.getElementById("detail-desc").textContent = item.desc || "暂无简介。";

  const playBtn = document.getElementById("detail-play");
  playBtn.href = mainSiteDetailUrl(item);

  // 进入详情页也记入最近浏览（置顶）
  pushRecent(item);
}

document.addEventListener("DOMContentLoaded", () => {
  if (document.getElementById("recent-posters")) initHome();
  if (document.getElementById("result-grid")) initSearch();
  if (document.getElementById("detail-root")) initDetail();
});
