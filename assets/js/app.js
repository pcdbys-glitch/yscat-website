/* ============================================================
   影视猫 yscat.cc 新站原型 - 模块数据与渲染
   模块：词条数据 / 分类数据 / 词条渲染 / 分类卡片渲染
   链接保留指向 ysmao.cc 对应页面
   ============================================================ */

// ---------- 数据模块 ----------
const HOT_WORDS = [
  "飞驰人生3", "凡人修仙传", "仙逆", "现在就出发", "剑来",
  "逐玉", "蜘蛛侠", "九门", "低智商犯罪", "斗破苍穹",
];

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

// 搜索：跳转到主站搜索（原型阶段复用主站首页链接）
function bindSearchForms() {
  document.querySelectorAll("form.search-box").forEach((form) => {
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      const input = form.querySelector("input[name=q]");
      const kw = input ? input.value.trim() : "";
      // 原型阶段：跳转主站；后续接自有搜索页再改这里
      window.location.href = kw ? `https://ysmao.cc/?q=${encodeURIComponent(kw)}` : "https://ysmao.cc/";
    });
  });
}

// ---------- 渲染模块 ----------
function renderChipRow(containerId, words) {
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

document.addEventListener("DOMContentLoaded", () => {
  renderChipRow("hot-words", HOT_WORDS);
  renderChipRow("guess-words", GUESS_WORDS);
  renderCategories();
  bindSearchForms();
});
