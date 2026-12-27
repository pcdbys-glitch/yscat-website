/* ============================================================
   影视猫 yscat.cc 后台原型（静态前端演示）
   说明：
   - 纯前端，数据存 localStorage，不连服务器、不做真实鉴权；
   - 上线后由后端提供账号、内容与统计接口，本页仅为界面与交互原型；
   - 不修改线上安全边界：限流、校验、敏感词拦截均归后端。
   ============================================================ */

// ---------- 本地存储键 ----------
const ADMIN_KEY = "yscat_admin_account";
const SETTINGS_KEY = "yscat_admin_settings";
const WORDS_KEY = "yscat_admin_words";
const CATS_KEY = "yscat_admin_categories";
const SEARCH_LOG_KEY = "yscat_search_logs";
const AUTH_KEY = "yscat_admin_auth";

const DEFAULT_ACCOUNT = { username: "admin", password: "admin123" };
const DEFAULT_SETTINGS = {
  siteName: "影视猫",
  title: "影视猫_在线电视剧电影动漫短剧综艺大全_高清影视聚合入口",
  description: "影视猫是影视内容聚合入口，收录热门电视剧、电影、动漫、精品短剧与综艺，覆盖国产、港台、日韩、欧美等地区，支持按剧名搜索与分类浏览，详情一站直达，最新最热视听资源持续更新。",
  keywords: "影视猫,电视剧,电影,动漫,短剧,综艺,国产剧,港台剧,韩剧,日剧,欧美剧,精品短剧,在线观看,高清影视,影视大全",
  icp: "",
  footer: "影视猫 · 影视内容聚合入口 · 本站提供搜索与分类导航，详情与播放跳转至对应内容站点",
  captcha: {
    enabled: false,
    provider: "captchala",
    captchala: { appKey: "", product: "bind", action: "search", lang: "zh-CN" },
    vaptcha: { vid: "", type: "invisible", scene: 1, lang: "zh-CN" }
  }
};
const DEFAULT_CATS = [
  { name: "电视剧", url: "https://ysmao.cc/vodtype/2.html", desc: "国产 · 港台 · 日韩 · 欧美", color: "#e50914" },
  { name: "电影", url: "https://ysmao.cc/vodtype/1.html", desc: "动作 · 喜剧 · 爱情 · 科幻 · 恐怖", color: "#ff7a1a" },
  { name: "动漫", url: "https://ysmao.cc/vodtype/4.html", desc: "大陆 · 日韩 · 欧美", color: "#5b8cff" },
  { name: "精品短剧", url: "https://ysmao.cc/vodtype/29.html", desc: "微短剧 · 竖屏 · 快节奏", color: "#c05cff" },
  { name: "综艺", url: "https://ysmao.cc/vodtype/3.html", desc: "内地 · 日韩 · 港台 · 欧美", color: "#22c1a3" }
];
const DEFAULT_WORDS = [
  "陷入我们的热恋", "烟火人家", "切尔诺贝利", "利刃出鞘", "迷失",
  "xl上司", "择日飞升", "沙丘", "大梦归离", "双城之战",
  "生活大爆炸第八", "少林足球"
];

// ---------- 工具 ----------
function load(key, fallback) {
  try {
    const v = JSON.parse(localStorage.getItem(key));
    return v == null ? fallback : v;
  } catch {
    return fallback;
  }
}
function save(key, value) {
  localStorage.setItem(key, JSON.stringify(value));
}
function esc(s) {
  return String(s == null ? "" : s).replace(/[&<>"']/g, (ch) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  }[ch]));
}

// ---------- 视图元素 ----------
const loginView = document.getElementById("login-view");
const appView = document.getElementById("app-view");
const panelTitles = {
  dashboard: "概览",
  settings: "站点设置",
  categories: "分类与词条",
  account: "账号与数据"
};

// ---------- 登录 ----------
function showApp() {
  loginView.style.display = "none";
  appView.style.display = "flex";
  renderDashboard();
}

document.getElementById("login-form").addEventListener("submit", (e) => {
  e.preventDefault();
  const acc = load(ADMIN_KEY, DEFAULT_ACCOUNT);
  const u = document.getElementById("login-user").value.trim();
  const p = document.getElementById("login-pass").value;
  const err = document.getElementById("login-error");
  if (u === acc.username && p === acc.password) {
    sessionStorage.setItem(AUTH_KEY, "1");
    showApp();
  } else {
    err.textContent = "用户名或密码错误";
  }
});

document.getElementById("logout-btn").addEventListener("click", () => {
  sessionStorage.removeItem(AUTH_KEY);
  location.reload();
});

// ---------- 菜单切换 ----------
document.querySelectorAll(".admin-menu-item").forEach((btn) => {
  btn.addEventListener("click", () => {
    document.querySelectorAll(".admin-menu-item").forEach((b) => b.classList.remove("active"));
    btn.classList.add("active");
    const panel = btn.dataset.panel;
    Object.keys(panelTitles).forEach((key) => {
      document.getElementById("panel-" + key).style.display = key === panel ? "" : "none";
    });
    document.getElementById("panel-title").textContent = panelTitles[panel];
  });
});

// ---------- 概览 ----------
function renderDashboard() {
  const recent = load("yscat_recent_items", []);
  const words = load(WORDS_KEY, DEFAULT_WORDS);
  const cats = load(CATS_KEY, DEFAULT_CATS);
  const logs = load(SEARCH_LOG_KEY, {});
  const totalSearches = Object.values(logs).reduce((s, x) => s + Number(x.count || 0), 0);

  document.getElementById("stat-recent").textContent = recent.length;
  document.getElementById("stat-words").textContent = words.length;
  document.getElementById("stat-cats").textContent = cats.length;
  document.getElementById("stat-searches").textContent = totalSearches;

  const recentBox = document.getElementById("dash-recent");
  recentBox.innerHTML = recent.length
    ? recent.map((it) => `<div class="admin-row-line">
        <span class="admin-row-title">${esc(it.title)}</span>
        <span class="admin-row-meta">${esc(it.cast || it.rate || "")}</span>
      </div>`).join("")
    : `<div class="admin-empty">暂无浏览记录</div>`;

  const logEntries = Object.entries(logs).sort((a, b) => b[1].count - a[1].count);
  const searchBox = document.getElementById("dash-search");
  searchBox.innerHTML = logEntries.length
    ? logEntries.map(([word, info]) => `<div class="admin-row-line">
        <span class="admin-row-title">${esc(word)}</span>
        <span class="admin-row-meta">${Number(info.count || 0)} 次</span>
      </div>`).join("")
    : `<div class="admin-empty">暂无搜索记录</div>`;
}

// ---------- 站点设置 ----------
function syncCaptchaBlock(form) {
  const prov = form.captchaProvider.value;
  const clBlock = document.getElementById("block-captchala");
  const vpBlock = document.getElementById("block-vaptcha");
  if (clBlock) clBlock.hidden = prov !== "captchala";
  if (vpBlock) vpBlock.hidden = prov !== "vaptcha";
}

function fillSettings() {
  const s = load(SETTINGS_KEY, DEFAULT_SETTINGS);
  const form = document.getElementById("settings-form");
  const c = s.captcha || {};
  const cl = c.captchala || {};
  const vp = c.vaptcha || {};
  form.siteName.value = s.siteName || "";
  form.title.value = s.title || "";
  form.description.value = s.description || "";
  form.keywords.value = s.keywords || "";
  form.icp.value = s.icp || "";
  form.footer.value = s.footer || "";

  form.captchaEnabled.checked = !!c.enabled;
  form.captchaProvider.value = c.provider === "vaptcha" ? "vaptcha" : "captchala";
  form.clAppKey.value = cl.appKey || "";
  form.clProduct.value = cl.product || "bind";
  form.clAction.value = cl.action || "search";
  form.vpVid.value = vp.vid || "";
  form.vpType.value = vp.type || "invisible";
  form.vpScene.value = vp.scene != null ? vp.scene : 1;
  syncCaptchaBlock(form);
}

document.getElementById("settings-form").addEventListener("submit", (e) => {
  e.preventDefault();
  const form = e.target;
  const captcha = {
    enabled: form.captchaEnabled.checked,
    provider: form.captchaProvider.value,
    captchala: {
      appKey: form.clAppKey.value.trim(),
      product: form.clProduct.value,
      action: form.clAction.value.trim() || "search",
      lang: "zh-CN"
    },
    vaptcha: {
      vid: form.vpVid.value.trim(),
      type: form.vpType.value,
      scene: Number(form.vpScene.value || 1),
      lang: "zh-CN"
    }
  };
  save(SETTINGS_KEY, {
    siteName: form.siteName.value.trim(),
    title: form.title.value.trim(),
    description: form.description.value.trim(),
    keywords: form.keywords.value.trim(),
    icp: form.icp.value.trim(),
    footer: form.footer.value.trim(),
    captcha
  });
  const msg = document.getElementById("settings-msg");
  msg.textContent = "已保存到本地（原型）";
  setTimeout(() => (msg.textContent = ""), 2000);
});

// 切换厂商时显隐对应参数字段
document.getElementById("settings-form").addEventListener("change", (e) => {
  if (e.target.name === "captchaProvider") syncCaptchaBlock(e.target.form);
});

// ---------- 分类与词条 ----------
function renderCategories() {
  const cats = load(CATS_KEY, DEFAULT_CATS);
  document.getElementById("cat-list").innerHTML = cats
    .map((c) => `<tr>
      <td><span class="admin-dot" style="background:${esc(c.color)}"></span>${esc(c.name)}</td>
      <td class="admin-mono">${esc(c.url)}</td>
      <td>${esc(c.desc)}</td>
    </tr>`).join("");
}

function fillWords() {
  const words = load(WORDS_KEY, DEFAULT_WORDS);
  document.getElementById("words-area").value = words.join("\n");
}

document.getElementById("words-save").addEventListener("click", () => {
  const lines = document.getElementById("words-area").value
    .split("\n").map((w) => w.trim()).filter(Boolean);
  const unique = [...new Set(lines)];
  save(WORDS_KEY, unique);
  const msg = document.getElementById("words-msg");
  msg.textContent = `已保存 ${unique.length} 个词条`;
  setTimeout(() => (msg.textContent = ""), 2000);
  renderDashboard();
});

document.getElementById("words-add").addEventListener("click", () => {
  const area = document.getElementById("words-area");
  area.value = area.value.trim() + "\n";
  area.focus();
});

// ---------- 账号与数据 ----------
function fillAccount() {
  const acc = load(ADMIN_KEY, DEFAULT_ACCOUNT);
  document.getElementById("account-form").username.value = acc.username || "";
}

document.getElementById("account-form").addEventListener("submit", (e) => {
  e.preventDefault();
  const form = e.target;
  const acc = load(ADMIN_KEY, DEFAULT_ACCOUNT);
  const next = { username: form.username.value.trim() || acc.username, password: acc.password };
  if (form.password.value) next.password = form.password.value;
  save(ADMIN_KEY, next);
  const msg = document.getElementById("account-msg");
  msg.textContent = "账号已保存到本地（原型）";
  setTimeout(() => (msg.textContent = ""), 2000);
});

function renderSearchLogs() {
  const logs = load(SEARCH_LOG_KEY, {});
  const entries = Object.entries(logs).sort((a, b) => b[1].count - a[1].count);
  document.getElementById("search-log-list").innerHTML = entries.length
    ? entries.map(([word, info]) => `<tr>
        <td>${esc(word)}</td>
        <td>${Number(info.count || 0)}</td>
        <td>${esc(info.time || "-")}</td>
      </tr>`).join("")
    : `<tr><td colspan="3" class="admin-empty">暂无搜索记录</td></tr>`;
}

// ---------- 初始化 ----------
if (sessionStorage.getItem(AUTH_KEY) === "1") {
  showApp();
} else {
  loginView.style.display = "flex";
}
fillSettings();
renderCategories();
fillWords();
fillAccount();
renderSearchLogs();

// 面板直达：?panel=settings 登录后直接打开对应面板（不绕过登录校验）
const initPanel = new URLSearchParams(location.search).get("panel");
if (initPanel) {
  const target = document.querySelector(`.admin-menu-item[data-panel="${initPanel}"]`);
  if (target) target.click();
}
