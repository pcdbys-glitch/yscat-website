/* ============================================================
   影视猫原型 - 共享脚本
   当前为静态占位数据，后续对接苹果CMS API 时替换为接口请求
   ============================================================ */

// 占位影片数据（来源：ysmao.cc 旧站真实词条，仅作原型展示）
const PLACEHOLDER_ITEMS = [
  { id: 1,  title: "书虫侦探：命运之冠",   ep: "第2集完结", rate: "3.0", cast: "马克·加蒂斯 波利·沃克" },
  { id: 2,  title: "告解",                 ep: "第1集",    rate: "5.0", cast: "高桥文哉 田中泯 黑岛结菜" },
  { id: 3,  title: "记得吻过",             ep: "第1集",    rate: "6.0", cast: "廷纳西特·伊萨拉蓬彭" },
  { id: 4,  title: "爱情来了",             ep: "第41集",   rate: "4.0", cast: "安喜延" },
  { id: 5,  title: "异能研究所第二季",     ep: "第8集完结", rate: "4.0", cast: "本·巴恩斯 乔·弗瑞曼" },
  { id: 6,  title: "爱的烙印",             ep: "第7集",    rate: "9.0", cast: "" },
  { id: 7,  title: "文武",                 ep: "第12集",   rate: "2.0", cast: "李贤旭 张赫 金康宇" },
  { id: 8,  title: "小镇魔发师第二季",     ep: "第4集",    rate: "8.0", cast: "朴宝剑 李相二 高庚杓" },
  { id: 9,  title: "樱笋",                 ep: "第7集",    rate: "6.0", cast: "王翊辰 王泽阳" },
  { id: 10, title: "神之珠",               ep: "第6集",    rate: "7.0", cast: "安普贤 李星民 尹筠相" },
  { id: 11, title: "寒夜怪谈",             ep: "正片",     rate: "3.0", cast: "约翰尼·德普 鲁伯特·格林特" },
  { id: 12, title: "葬礼上的死亡",         ep: "正片",     rate: "1.0", cast: "佐伊·索尔达娜 詹姆斯·麦斯登" },
  { id: 13, title: "云边孤桥",             ep: "HD国语",   rate: "1.0", cast: "" },
  { id: 14, title: "行走之人",             ep: "正片",     rate: "10.0", cast: "科拉·奎尼亚 苏珊·热朗" },
  { id: 15, title: "捕雨者",               ep: "HD中字",   rate: "1.0", cast: "李梅 达德利·奥肖内西" },
  { id: 16, title: "无上神帝",             ep: "更新至668集", rate: "3.0", cast: "" },
  { id: 17, title: "万界独尊",             ep: "更新至510集", rate: "8.0", cast: "" },
  { id: 18, title: "万古神帝",             ep: "更新至45集", rate: "1.0", cast: "" },
  { id: 19, title: "折金枝",               ep: "全15集",   rate: "1.0", cast: "" },
  { id: 20, title: "仙逆",                 ep: "第172集",  rate: "9.0", cast: "" },
  { id: 21, title: "灵武大陆",             ep: "第243集",  rate: "6.0", cast: "" },
  { id: 22, title: "钻石王牌第四季",       ep: "第24集",   rate: "2.0", cast: "逢坂良太 岛崎信长" },
  { id: 23, title: "青之芦苇第二季",       ep: "第12集",   rate: "1.0", cast: "大铃功起 橘龙丸" },
  { id: 24, title: "我家的熊孩子",         ep: "第261220期", rate: "5.0", cast: "申东烨 徐章勋 韩惠珍" },
  { id: 25, title: "两天一夜第四季",       ep: "第261220期", rate: "1.0", cast: "金钟民 文世允" },
  { id: 26, title: "全知干预视角",         ep: "第261219期", rate: "5.0", cast: "李英子 金生珉 全炫茂" },
  { id: 27, title: "非你莫属2026",         ep: "第20261220期", rate: "9.0", cast: "" },
  { id: 28, title: "Running Man",         ep: "第261220期", rate: "8.0", cast: "刘在锡 河东勋 李光洙" },
];

// 榜单 Top10
const RANK_ITEMS = [
  { name: "你却爱着一个他", ep: "第20集完结" },
  { name: "锦月如歌",       ep: "第36集完结" },
  { name: "良陈美锦",       ep: "第40集已完结" },
  { name: "罚罪2",          ep: "全40集" },
  { name: "触我所爱",       ep: "第10集完结" },
  { name: "好想做一次第一季", ep: "第10集完结" },
  { name: "双程",           ep: "第12集完结" },
  { name: "泰版我让最想被拥抱的男人给威胁了", ep: "第11集" },
  { name: "玉簟秋",         ep: "第40集已完结" },
  { name: "你给我的喜欢",   ep: "第28集完结" },
];

function renderPosterCard(item, opts = {}) {
  const rankBadge = opts.rank
    ? `<span class="badge-rank ${opts.rank <= 3 ? "top" : ""}">${opts.rank}</span>`
    : "";
  return `
    <a class="poster-card" href="xq.html?id=${item.id}">
      <div class="poster-thumb">
        ${rankBadge}
        <span class="badge-rate">★ ${item.rate}</span>
        <span class="badge-ep">${item.ep}</span>
        <span>海报占位</span>
      </div>
      <div class="poster-info">
        <div class="title">${item.title}</div>
        <div class="meta">${item.cast || "—"}</div>
      </div>
    </a>`;
}

function renderRankList(containerId, list) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.innerHTML = list.map((it, i) => `
    <div class="rank-item">
      <span class="rank-no ${i < 3 ? "top" : ""}">${i + 1}</span>
      <span class="rank-name">${it.name}</span>
      <span class="rank-ep">${it.ep}</span>
    </div>`).join("");
}

// 首页：按板块分组渲染（占位，后续可替换为接口数据）
function renderHomeSections() {
  const sections = [
    { gridId: "grid-tv",    items: PLACEHOLDER_ITEMS.slice(0, 10) },
    { gridId: "grid-movie", items: PLACEHOLDER_ITEMS.slice(10, 15) },
    { gridId: "grid-short", items: PLACEHOLDER_ITEMS.slice(15, 19) },
    { gridId: "grid-anime", items: PLACEHOLDER_ITEMS.slice(19, 23) },
    { gridId: "grid-variety", items: PLACEHOLDER_ITEMS.slice(23, 28) },
  ];
  sections.forEach((sec) => {
    const box = document.getElementById(sec.gridId);
    if (!box) return;
    box.innerHTML = sec.items.map((it) => renderPosterCard(it)).join("");
  });
  renderRankList("rank-tv", RANK_ITEMS);
  renderRankList("rank-movie", RANK_ITEMS.slice().reverse());
}

// 搜索页：简单本地过滤原型
function runSearchPage() {
  const topForm = document.getElementById("search-form");
  const topInput = document.getElementById("search-input");
  const inlineForm = document.getElementById("search-form-inline");
  const inlineInput = document.getElementById("search-input-inline");
  const grid = document.getElementById("search-result-grid");
  const countEl = document.getElementById("result-count");
  const emptyEl = document.getElementById("empty-state");
  const tabs = document.querySelectorAll("#filter-tabs a");
  if (!grid) return;

  let activeFilter = "all";
  const params = new URLSearchParams(location.search);
  const initialKw = params.get("q") || "";
  if (topInput && initialKw) topInput.value = initialKw;
  if (inlineInput) inlineInput.value = initialKw;

  // 原型阶段：给占位数据补一个分类字段，用于筛选
  const CATEGORY_MAP = {
    1: "tv", 2: "tv", 3: "tv", 4: "tv", 5: "tv", 6: "tv", 7: "tv", 8: "tv", 9: "tv", 10: "tv",
    11: "movie", 12: "movie", 13: "movie", 14: "movie", 15: "movie",
    16: "short", 17: "short", 18: "short", 19: "short",
    20: "anime", 21: "anime", 22: "anime", 23: "anime",
    24: "variety", 25: "variety", 26: "variety", 27: "variety", 28: "variety",
  };

  function doSearch(kw) {
    kw = (kw || "").trim().toLowerCase();
    let list = PLACEHOLDER_ITEMS.filter(
      (it) =>
        !kw ||
        it.title.toLowerCase().includes(kw) ||
        (it.cast || "").toLowerCase().includes(kw)
    );
    if (activeFilter !== "all") {
      list = list.filter((it) => CATEGORY_MAP[it.id] === activeFilter);
    }
    if (countEl) {
      countEl.textContent = kw
        ? `“${kw}” 的搜索结果（${list.length} 条）`
        : `全部内容（${list.length} 条）`;
    }
    emptyEl.style.display = list.length ? "none" : "block";
    grid.innerHTML = list.map((it) => renderPosterCard(it)).join("");
  }

  function bindForm(form, input) {
    if (!form) return;
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      const kw = input ? input.value : "";
      if (topInput) topInput.value = kw;
      if (inlineInput) inlineInput.value = kw;
      history.replaceState(null, "", `search.html?q=${encodeURIComponent(kw)}`);
      doSearch(kw);
    });
  }
  bindForm(topForm, topInput);
  bindForm(inlineForm, inlineInput);

  tabs.forEach((tab) => {
    tab.addEventListener("click", (e) => {
      e.preventDefault();
      tabs.forEach((t) => t.classList.remove("active"));
      tab.classList.add("active");
      activeFilter = tab.dataset.filter;
      doSearch((topInput && topInput.value) || (inlineInput && inlineInput.value) || "");
    });
  });

  doSearch(initialKw);
}

document.addEventListener("DOMContentLoaded", () => {
  if (document.getElementById("grid-tv")) renderHomeSections();
  if (document.getElementById("search-result-grid")) runSearchPage();
});
