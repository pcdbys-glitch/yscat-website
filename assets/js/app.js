/* ============================================================
   影视猫 yscat.cc 新站原型 - 模块数据 / 渲染 / 浏览记录
   数据结构（对齐后续接口）：{ id, title, pic, rate, ep, cast }
   浏览记录存 localStorage，首页「最近浏览」用封面展示
   ============================================================ */

// ---------- 数据模块 ----------
// 热门影视（原型占位；接口返回字段：id / title / pic / rate / ep / cast）
const HOT_POSTERS = [
  { id: 1,  title: "飞驰人生3",   pic: "", rate: "8.6", ep: "正片",   cast: "沈腾 尹正" },
  { id: 2,  title: "凡人修仙传", pic: "", rate: "9.4", ep: "更新至72集", cast: "" },
  { id: 3,  title: "仙逆",       pic: "", rate: "9.1", ep: "第172集", cast: "" },
  { id: 4,  title: "现在就出发", pic: "", rate: "7.8", ep: "更新至12期", cast: "沈腾 范丞丞" },
  { id: 5,  title: "剑来",       pic: "", rate: "8.9", ep: "更新至40集", cast: "" },
  { id: 6,  title: "逐玉",       pic: "", rate: "8.2", ep: "更新至18集", cast: "张凌赫 田曦薇" },
  { id: 7,  title: "蜘蛛侠",     pic: "", rate: "8.0", ep: "正片",   cast: "汤姆·赫兰德" },
  { id: 8,  title: "九门",       pic: "", rate: "7.5", ep: "更新至24集", cast: "" },
  { id: 9,  title: "低智商犯罪", pic: "", rate: "8.3", ep: "正片",   cast: "" },
  { id: 10, title: "斗破苍穹",   pic: "", rate: "9.0", ep: "更新至158集", cast: "" },
];

// 猜你喜欢词条（旧站词条）
const GUESS_WORDS = [
  "陷入我们的热恋", "烟火人家", "切尔诺贝利", "利刃出鞘", "迷失",
  "xl上司", "择日飞升", "沙丘", "大梦归离", "双城之战",
  "生活大爆炸第八", "少林足球", "不擅交际的未亡人雪女与诅咒戒指", "法国空姐",
  "地雷格力高", "真探", "大哥哥你一个人吗", "马戏", "集中营", "深流",
];

const CATEGORIES = [
  { title: "电视剧", desc: "最新国产剧、港台剧、日韩剧、欧美剧", url: "https://ysmao.cc/vodtype/2.html" },
  { title: "电影",   desc: "动作、喜剧、爱情、科幻、恐怖全类型",   url: "https://ysmao.cc/vodtype/1.html" },
  { title: "动漫",   desc: "大陆动漫、日韩动漫、欧美动漫",         url: "https://ysmao.cc/vodtype/4.html" },
  { title: "精品短剧", desc: "热门微短剧、竖屏剧、快节奏剧情",     url: "https://ysmao.cc/vodtype/29.html" },
  { title: "综艺",   desc: "内地、日韩、港台、欧美热门综艺",       url: "https://ysmao.cc/vodtype/3.html" },
];

// 搜索页原型数据（模拟接口返回，含海报 pic 与 id）
const SEARCH_DATA = [
  { id: 1,  title: "飞驰人生3",   pic: "", rate: "8.6", ep: "正片",   cast: "沈腾 尹正" },
  { id: 2,  title: "凡人修仙传", pic: "", rate: "9.4", ep: "更新至72集", cast: "" },
  { id: 3,  title: "仙逆",       pic: "", rate: "9.1", ep: "第172集", cast: "" },
  { id: 4,  title: "剑来",       pic: "", rate: "8.9", ep: "更新至40集", cast: "" },
  { id: 5,  title: "逐玉",       pic: "", rate: "8.2", ep: "更新至18集", cast: "张凌赫 田曦薇" },
  { id: 6,  title: "蜘蛛侠：英雄无归", pic: "", rate: "8.0", ep: "正片", cast: "汤姆·赫兰德" },
  { id: 7,  title: "双城之战",   pic: "", rate: "9.2", ep: "第二季完结", cast: "" },
  { id: 8,  title: "沙丘",       pic: "", rate: "7.9", ep: "正片",   cast: "提莫西·查拉梅" },
  { id: 9,  title: "大梦归离",   pic: "", rate: "8.1", ep: "更新至30集", cast: "侯明昊 陈都灵" },
  { id: 10, title: "择日飞升",   pic: "", rate: "7.7", ep: "更新至26集", cast: "" },
  { id: 11, title: "迷失",       pic: "", rate: "8.6", ep: "全6季",   cast: "马修·福克斯" },
  { id: 12, title: "利刃出鞘",   pic: "", rate: "7.9", ep: "正片",   cast: "丹尼尔·克雷格" },
];

// ---------- 浏览记录模块（localStorage） ----------
const RECENT_KEY = "yscat_recent_items";
const RECENT_MAX = 10;

function loadRecent() {
  try { return JSON.parse(localStorage.getItem(RECENT_KEY)) || []; }
  catch { return []; }
}

// 点击条目时记录：去重、置顶、限长
function pushRecent(item) {
  if (!item || !item.id) return;
  const list = loadRecent().filter((it) => String(it.id) !== String(item.id));
  list.unshift(item);
  localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
}

// ---------- 渲染模块 ----------
// 详情页跳转：原型阶段带 id 参数；后续接自有详情页再改
function detailUrl(item) {
  return `xq.html?id=${item.id}`;
}

function posterCardHTML(item) {
  const pic = item.pic
    ? `<img src="${item.pic}" alt="${item.title}" loading="lazy" />`
    : `<span class="thumb-placeholder">海报占位</span>`;
  return `
    <a class="poster-card" href="${detailUrl(item)}" data-id="${item.id}">
      <div class="poster-thumb">
        ${pic}
        <span class="badge-rate">★ ${item.rate}</span>
        <span class="badge-ep">${item.ep}</span>
      </div>
      <div class="poster-info">
        <div class="title">${item.title}</div>
        <div class="meta">${item.cast || "—"}</div>
      </div>
    </a>`;
}

function renderPosterGrid(containerId, list) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.innerHTML = list.map(posterCardHTML).join("");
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

// 记录点击：委托绑定到海报网格，点击后把整条数据写入浏览记录
function bindRecentTrack(containerId) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.addEventListener("click", (e) => {
    const card = e.target.closest(".poster-card");
    if (!card) return;
    const id = card.dataset.id;
    const item = [...HOT_POSTERS, ...SEARCH_DATA].find((it) => String(it.id) === String(id));
    if (item) pushRecent(item);
  });
}

// ---------- 首页 ----------
function initHome() {
  renderPosterGrid("hot-posters", HOT_POSTERS);
  renderChips("guess-words", GUESS_WORDS);
  renderCategories();

  // 最近浏览
  const recent = loadRecent();
  const recentSection = document.getElementById("recent-section");
  if (recent.length && recentSection) {
    recentSection.style.display = "";
    renderPosterGrid("recent-posters", recent);
  }
  bindRecentTrack("hot-posters");
  bindRecentTrack("recent-posters");
}

// ---------- 搜索页 ----------
function initSearch() {
  const form = document.getElementById("search-form");
  const input = document.getElementById("search-input");
  const grid = document.getElementById("result-grid");
  const countEl = document.getElementById("result-count");
  const emptyEl = document.getElementById("empty-state");
  if (!form || !grid) return;

  const params = new URLSearchParams(location.search);
  const initialKw = params.get("q") || "";
  if (input) input.value = initialKw;

  function doSearch(kw) {
    kw = (kw || "").trim().toLowerCase();
    const list = kw
      ? SEARCH_DATA.filter(
          (it) =>
            it.title.toLowerCase().includes(kw) ||
            (it.cast || "").toLowerCase().includes(kw)
        )
      : SEARCH_DATA;
    if (countEl) {
      countEl.textContent = kw
        ? `“${kw}” 的搜索结果（${list.length} 条）`
        : `全部内容（${list.length} 条）`;
    }
    emptyEl.style.display = list.length ? "none" : "block";
    grid.innerHTML = list.map(posterCardHTML).join("");
  }

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    const kw = input ? input.value.trim() : "";
    history.replaceState(null, "", `search.html?q=${encodeURIComponent(kw)}`);
    doSearch(kw);
  });

  // 点击结果记录到最近浏览
  grid.addEventListener("click", (e) => {
    const card = e.target.closest(".poster-card");
    if (!card) return;
    const id = card.dataset.id;
    const item = SEARCH_DATA.find((it) => String(it.id) === String(id));
    if (item) pushRecent(item);
  });

  doSearch(initialKw);
}

document.addEventListener("DOMContentLoaded", () => {
  if (document.getElementById("hot-posters")) initHome();
  if (document.getElementById("result-grid")) initSearch();
});
