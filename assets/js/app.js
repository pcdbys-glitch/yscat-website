/* ============================================================
   影视猫前台交互
   - 首页热播按服务端全站影片点击次数排序；本地记录仅用于详情离线回退；
   - 首页先搜索再跳转；搜索页消费一次性结果并支持手动搜索；
   - 搜索限流、内容 API 请求和人机验证票据校验均由服务端执行；
   - 详情页只展示海报、评分、主演、简介，并跳转主站播放页。
   ============================================================ */

// ---------- 常量模块 ----------
const RECENT_KEY = "yscat_recent_items";
const RECENT_MAX = 10;
const MAX_KEYWORD_LEN = 30;
// 人机验证官方 CDN（按需动态加载，不在首页常驻两家脚本）
const CAPTCHALA_CDN = "https://cdn.captcha-cdn.net/captchala-loader.js";
const VAPTCHA_CDN = "https://c4.vaptcha.com/src/v4.js";

// 首页数据采用“缓存先展示、接口后台更新”，避免刷新后空等接口。
const HOME_CACHE_TTL = 24 * 60 * 60 * 1000;
const HOME_HOT_CACHE_KEY = "yscat_home_hot_v1";
const HOME_RECOMMEND_CACHE_KEY = "yscat_home_recommend_v1";

function readHomeCache(key) {
  try {
    const cached = JSON.parse(localStorage.getItem(key) || "null");
    if (!cached || !Array.isArray(cached.items) || !Number.isFinite(cached.savedAt)) return null;
    if (Date.now() - cached.savedAt > HOME_CACHE_TTL) return null;
    return cached.items;
  } catch (_) { return null; }
}

function writeHomeCache(key, items) {
  try {
    localStorage.setItem(key, JSON.stringify({savedAt:Date.now(),items}));
  } catch (_) {}
}

// ---------- 浏览记录模块（localStorage） ----------
function loadRecent() {
  try { const data = JSON.parse(localStorage.getItem(RECENT_KEY)); return Array.isArray(data) ? data : []; }
  catch { return []; }
}

function pushRecent(item) {
  if (!item || !item.id) return;
  const list = loadRecent().filter((it) => String(it.id) !== String(item.id));
  list.unshift(item);
  try { localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX))); } catch {}
}

// ---------- 工具模块 ----------
// 关键词清洗：去首尾空白、限长，避免脏字符；后续接口侧需再做一次校验与限流
function sanitizeKeyword(raw) {
  return (raw || "").trim().slice(0, MAX_KEYWORD_LEN);
}

// 自有详情页跳转：yscat 域内详情页 xq.html?id=xxx
function detailUrl(item) {
  return `detail.php?id=${encodeURIComponent(item.id)}`;
}

// 主站详情页：详情页“进入播放”按钮跳转目标
function mainSiteDetailUrl(item) {
  return `https://ysmao.cc/xq/${encodeURIComponent(item.id)}.html`;
}

// 从 URL 取查询参数
function getQueryParam(name) {
  const params = new URLSearchParams(location.search);
  return params.get(name) || "";
}

// ---------- 人机验证模块（配置由后端提供；可信校验归后端） ----------
// 按需注入外部脚本；区分加载中、成功和失败，避免失败脚本被误判为已加载。
function loadScript(src) {
  return new Promise((resolve, reject) => {
    let el = document.querySelector('script[src="' + src + '"]');
    if (el && el.dataset.loadState === "loaded") { resolve(); return; }
    if (el && el.dataset.loadState === "failed") {
      el.remove();
      el = null;
    }
    const finish = (error) => {
      clearTimeout(timer);
      if (error) {
        if (el) el.dataset.loadState = "failed";
        reject(error);
      } else {
        el.dataset.loadState = "loaded";
        resolve();
      }
    };
    const timer = setTimeout(() => finish(new Error("captcha_script_timeout")), 15000);
    if (!el) {
      el = document.createElement("script");
      el.src = src;
      el.async = true;
      el.dataset.loadState = "loading";
      el.addEventListener("load", () => finish(), {once:true});
      el.addEventListener("error", () => finish(new Error("captcha_script_failed")), {once:true});
      document.head.appendChild(el);
    } else {
      el.addEventListener("load", () => finish(), {once:true});
      el.addEventListener("error", () => finish(new Error("captcha_script_failed")), {once:true});
    }
  });
}

// CaptchaLa：点击搜索后打开验证弹窗，通过后 onSuccess 返回 pt_ 票据
function runCaptchaLa(cfg) {
  return new Promise((resolve, reject) => {
    let inst;
    let settled = false;
    let closeTimer;
    const finish = (error, value) => {
      if (settled) return;
      settled = true;
      clearTimeout(timer);
      clearTimeout(closeTimer);
      // Destroy can itself emit close; mark settled before calling it.
      try { if (inst && typeof inst.destroy === "function") inst.destroy(); } catch (_) {}
      error ? reject(error) : resolve(value);
    };
    const timer = setTimeout(() => finish(new Error("验证超时，请重试")), 60000);
    loadScript(CAPTCHALA_CDN).then(() => {
      if (typeof window.loadCaptchala !== "function") {
        finish(new Error("验证码 SDK 初始化入口不存在"));
        return;
      }
      window.loadCaptchala(() => {
        try {
          if (!window.Captchala || typeof window.Captchala.init !== "function") throw new Error("sdk_unavailable");
          inst = window.Captchala.init({appKey:cfg.appKey, product:"popup", action:"search", lang:cfg.lang});
          if (!inst || typeof inst.verify !== "function") throw new Error("instance_unavailable");
          inst.onSuccess(res => res && res.token ? finish(null,res.token) : finish(new Error("验证票据无效")));
          inst.onError(() => finish(new Error("验证失败，请重试")));
          inst.onClose(() => {
            // A successful popup may close just before onSuccess arrives.
            // Defer cancellation briefly so the pass token wins that race.
            if (!settled) closeTimer = setTimeout(() => finish(new Error("已取消验证")), 500);
          });
          inst.verify();
        } catch (_) { finish(new Error("验证码初始化失败")); }
      });
    }).catch(() => finish(new Error("验证码加载失败")));
  });
}

async function runVaptcha(cfg) {
  await loadScript(VAPTCHA_CDN);
  if (typeof window.vaptcha !== "function") throw new Error("验证码加载失败");
  let anchor = document.getElementById("vaptcha-container");
  if (!anchor) {
    anchor = document.createElement("div");
    anchor.id = "vaptcha-container";
    document.body.appendChild(anchor);
  }
  let instance;
  let initTimer;
  try {
    instance = await Promise.race([window.vaptcha({vid:cfg.vid,container:"#vaptcha-container",lang:cfg.lang}), new Promise((_,reject) => {
      initTimer = setTimeout(() => reject(new Error("验证码初始化超时，请重试")), 15000);
    })]);
  } finally {
    clearTimeout(initTimer);
  }
  let timer;
  try {
    const result = await Promise.race([instance.validate(), new Promise((_,reject) => {
      timer = setTimeout(() => reject(new Error("验证超时，请重试")), 60000);
    })]);
    if (!result || !result.token || !result.knock || !result.ip || typeof result.dfu !== "string") throw new Error("验证未完成，请重试");
    return {token:result.token,knock:result.knock,dfu:result.dfu,ip:result.ip};
  } finally {
    clearTimeout(timer);
  }
}

async function requestCaptcha() {
  let response;
  try {
    response = await fetch("api/index.php?route=search/config", {
      cache:"no-store",
      headers:{"Accept":"application/json"}
    });
  } catch (_) {
    throw new Error("无法连接本站搜索服务，请检查网站 API 是否正常运行");
  }
  let cfg;
  try {
    cfg = await response.json();
  } catch (_) {
    throw new Error("本站搜索配置接口返回了非 JSON 内容，请检查 PHP/API 部署");
  }
  if (!response.ok) {
    const messages = {
      verification_not_configured:"后台已启用人机验证，但验证服务凭据尚未配置",
      invalid_captcha_config:"人机验证配置无效，请联系站点管理员",
      internal_error:"本站后端发生异常，请检查 PHP 错误日志",
      storage_unavailable:"本站文件存储目录不可用，请检查 storage/data 的目录权限",
      php_version_unsupported:"服务器 PHP 版本过低，无法运行搜索服务"
    };
    throw new Error(messages[cfg.error] || "本站搜索配置接口异常（HTTP " + response.status + "）");
  }
  if (!cfg.enabled) return {provider:"",token:""};
  if (cfg.provider === "vaptcha") return {provider:"vaptcha",proof:await runVaptcha(cfg.vaptcha)};
  if (cfg.provider === "captchala") return {provider:"captchala",token:await runCaptchaLa(cfg.captchala)};
  throw new Error("搜索验证配置不受支持");
}

// ---------- 渲染模块 ----------
function safeImageURL(value) {
  if (typeof value !== "string" || !value.trim()) return "";
  try {
    const url = new URL(value, location.href);
    // Keep the provider's exact HTTP/HTTPS scheme. The server-rendered posters
    // use this URL unchanged; forcing HTTP image hosts to HTTPS can break them.
    return ["http:", "https:"].includes(url.protocol) ? url.href : "";
  } catch { return ""; }
}

// Try a privacy-preserving request if the default referrer is rejected.
// A failed poster must not leave a broken-image icon or remove the movie card.
function watchPosterImages(root) {
  if (!root || root._posterImagesWatched) return;
  root._posterImagesWatched = true;
  root.addEventListener("error", event => {
    const img = event.target;
    if (!img || img.tagName !== "IMG") return;
    if (img.dataset.posterRetry !== "1") {
      img.dataset.posterRetry = "1";
      img.referrerPolicy = "no-referrer";
      img.src = img.src;
      return;
    }
    const placeholder = document.createElement("span");
    placeholder.className = "thumb-placeholder";
    placeholder.textContent = "暂无海报";
    img.replaceWith(placeholder);
  }, true);
}
// Search and detail use the same immediate poster loading path.
function createPosterImage(item) {
  const pic = safeImageURL(item.pic);
  const image = document.createElement(pic ? "img" : "span");
  if (pic) {
    // Match the working server-rendered posters: send no Referer to image hosts.
    image.referrerPolicy = "no-referrer";
    image.decoding = "async";
    image.alt = item.title || "";
    image.src = pic;
  } else {
    image.className = "thumb-placeholder";
    image.textContent = "暂无海报";
  }
  return image;
}

function createSearchPosterCard(item) {
  const card = document.createElement("a");
  card.className = "poster-card";
  card.href = detailUrl(item);
  card.dataset.id = String(item.id);
  const thumb = document.createElement("div");
  thumb.className = "poster-thumb";
  thumb.append(createPosterImage(item));
  const info = document.createElement("div");
  info.className = "poster-info";
  const title = document.createElement("div");
  title.className = "title";
  title.textContent = item.title || "";
  const meta = document.createElement("div");
  meta.className = "meta";
  meta.textContent = item.cast || "";
  info.append(title, meta);
  card.append(thumb, info);
  return card;
}

function posterCardHTML(item) {
  const escape = value => String(value ?? "").replace(/[&<>"']/g, ch =>
    ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[ch]);
  const pic = safeImageURL(item.pic);
  return `
    <a class="poster-card" href="${escape(detailUrl(item))}" data-id="${escape(item.id)}">
      <div class="poster-thumb">
        ${pic ? `<img src="${escape(pic)}" alt="${escape(item.title)}" loading="lazy" />` : '<span class="thumb-placeholder">海报占位</span>'}
      </div>
      <div class="poster-info">
        <div class="title">${escape(item.title)}</div>
        <div class="meta">${escape(item.cast)}</div>
      </div>
    </a>`;
}
function renderPosterRow(containerId, list) {
  const box = document.getElementById(containerId);
  if (!box) return;
  if (box._destroyAutoScroll) box._destroyAutoScroll();
  watchPosterImages(box);
  box.replaceChildren(...list.map(item => {
    const template = document.createElement('template');
    template.innerHTML = posterCardHTML(item).trim();
    return template.content.firstElementChild;
  }));
  initAutoScroll(box);
}

// ---------- 热播横向无缝滚动：独立轨道循环 ----------
const AUTO_SCROLL_SPEED = 25; // 像素/秒
function initAutoScroll(box) {
  if (!box || box._destroyAutoScroll) return;
  const originals = Array.from(box.children).filter(node => node.classList.contains('poster-card'));
  if (originals.length < 2) return;
  originals.forEach((card, index) => { card.dataset.rank = String(index + 1).padStart(2, '0'); });
  const track = document.createElement('div');
  track.className = 'hot-track';
  box.classList.add('hot-marquee');
  box.replaceChildren(track);
  originals.forEach(card => track.appendChild(card));
  originals.forEach(card => {
    const clone = card.cloneNode(true);
    clone.dataset.autoScrollClone = '1';
    clone.removeAttribute('data-rank');
    clone.setAttribute('aria-hidden', 'true');
    clone.setAttribute('tabindex', '-1');
    clone.style.pointerEvents = 'auto';
    clone.querySelectorAll('a,button,[tabindex]').forEach(el => el.setAttribute('tabindex', '-1'));
    clone.querySelectorAll('img').forEach(img => { img.loading = 'eager'; });
    track.appendChild(clone);
  });
  let cycleWidth = 0, offset = 0, lastTime = 0, rafId = 0, resumeTimer = 0;
  let paused = false;
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  const listeners = [];
  const listen = (target, type, handler, options) => {
    target.addEventListener(type, handler, options);
    listeners.push(() => target.removeEventListener(type, handler, options));
  };
  const measure = () => {
    const secondSet = track.children[originals.length];
    if (!secondSet) return;
    cycleWidth = secondSet.offsetLeft;
    offset = cycleWidth > 0 ? offset % cycleWidth : 0;
    track.style.transform = `translate3d(${-offset}px,0,0)`;
  };
  let activePointer = null, activeTouch = null, suppressClick = false, velocity = 0;
  const normalize = value => cycleWidth > 0 ? ((value % cycleWidth) + cycleWidth) % cycleWidth : 0;
  const paint = () => { track.style.transform = `translate3d(${-offset}px,0,0)`; };
  const pause = () => { paused = true; lastTime = 0; };
  const resume = () => { paused = false; lastTime = 0; };
  const pauseBriefly = () => {
    pause();
    clearTimeout(resumeTimer);
    resumeTimer = setTimeout(() => { if (!activePointer && !activeTouch) resume(); }, 1800);
  };
  function tick(now) {
    if (!document.hidden && !reduced.matches && cycleWidth > 0) {
      const dt = lastTime ? Math.min(now - lastTime, 32) : 0;
      if (!activePointer && !activeTouch && Math.abs(velocity) > 0.01) {
        offset = normalize(offset + velocity * dt);
        velocity *= Math.pow(0.94, dt / 16);
        paint();
      } else if (!paused && lastTime) {
        offset = normalize(offset + AUTO_SCROLL_SPEED * dt / 1000);
        paint();
      }
    }
    lastTime = (!document.hidden && !reduced.matches) ? now : 0;
    rafId = requestAnimationFrame(tick);
  }
  const finishDrag = event => {
    if (!activePointer || event.pointerId !== activePointer.id) return;
    const wasDragging = activePointer.dragging;
    activePointer = null;
    box.classList.remove('is-dragging');
    if (box.hasPointerCapture && box.hasPointerCapture(event.pointerId)) box.releasePointerCapture(event.pointerId);
    if (wasDragging) {
      suppressClick = true;
      setTimeout(() => { suppressClick = false; }, 400);
    }
    pauseBriefly();
  };
  listen(box, 'pointerdown', event => {
    if (event.pointerType === 'touch' || activePointer || activeTouch || event.button !== 0) return;
    velocity = 0;
    clearTimeout(resumeTimer);
    pause();
    activePointer = {id:event.pointerId, x:event.clientX, y:event.clientY, offset, dragging:false};
  });
  listen(box, 'pointermove', event => {
    if (!activePointer || event.pointerId !== activePointer.id) return;
    const dx = event.clientX - activePointer.x, dy = event.clientY - activePointer.y;
    if (!activePointer.dragging) {
      if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 6) return;
      if (Math.abs(dx) < 6 || Math.abs(dx) <= Math.abs(dy)) return;
      activePointer.dragging = true;
      box.classList.add('is-dragging');
      if (box.setPointerCapture) box.setPointerCapture(event.pointerId);
    }
    if (event.cancelable) event.preventDefault();
    offset = normalize(activePointer.offset - dx);
    paint();
  }, {passive:false});
  listen(document, 'pointerup', finishDrag);
  listen(document, 'pointercancel', finishDrag);
  listen(box, 'lostpointercapture', finishDrag);
  listen(box, 'click', event => {
    if (!suppressClick) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    suppressClick = false;
  }, true);
  // Touch gestures stay separate from mouse pointer capture so mobile browsers
  // do not interrupt a horizontal swipe after the first few pixels.
  listen(box, 'touchstart', event => {
    if (activeTouch || activePointer || event.touches.length !== 1) return;
    const touch = event.touches[0];
    velocity = 0;
    clearTimeout(resumeTimer);
    pause();
    activeTouch = {id:touch.identifier, x:touch.clientX, y:touch.clientY, lastX:touch.clientX, lastTime:performance.now(), offset, dragging:false, vertical:false};
  }, {passive:true});
  listen(box, 'touchmove', event => {
    if (!activeTouch) return;
    const touch = Array.from(event.touches).find(item => item.identifier === activeTouch.id);
    if (!touch) return;
    const dx = touch.clientX - activeTouch.x, dy = touch.clientY - activeTouch.y;
    if (!activeTouch.dragging) {
      if (activeTouch.vertical || (Math.abs(dy) > 6 && Math.abs(dy) >= Math.abs(dx))) { activeTouch.vertical = true; return; }
      if (Math.abs(dx) < 6) return;
      activeTouch.dragging = true;
      box.classList.add('is-dragging');
    }
    if (event.cancelable) event.preventDefault();
    const now = performance.now(), dt = Math.max(1, now - activeTouch.lastTime);
    velocity = (activeTouch.lastX - touch.clientX) / dt;
    activeTouch.lastX = touch.clientX;
    activeTouch.lastTime = now;
    offset = normalize(activeTouch.offset - dx);
    paint();
  }, {passive:false});
  const finishTouch = event => {
    if (!activeTouch || !Array.from(event.changedTouches).some(item => item.identifier === activeTouch.id)) return;
    if (activeTouch.dragging) {
      suppressClick = true;
      setTimeout(() => { suppressClick = false; }, 400);
      if (event.type === 'touchcancel' || performance.now() - activeTouch.lastTime > 80) velocity = 0;
    } else velocity = 0;
    activeTouch = null;
    box.classList.remove('is-dragging');
    pauseBriefly();
  };
  listen(document, 'touchend', finishTouch, {passive:true});
  listen(document, 'touchcancel', finishTouch, {passive:true});
  listen(box, 'wheel', event => {
    const delta = Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : (event.shiftKey ? event.deltaY : 0);
    if (!delta) return;
    if (event.cancelable) event.preventDefault();
    offset = normalize(offset + delta);
    paint();
    pauseBriefly();
  }, {passive:false});
  listen(box, 'dragstart', event => event.preventDefault());
  listen(document, 'visibilitychange', () => { lastTime = 0; });
  if (typeof reduced.addEventListener === 'function') listen(reduced, 'change', () => { lastTime = 0; });
  const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null;
  if (observer) observer.observe(box);
  measure();
  rafId = requestAnimationFrame(tick);
  box._destroyAutoScroll = () => {
    cancelAnimationFrame(rafId);
    clearTimeout(resumeTimer);
    listeners.forEach(remove => remove());
    if (observer) observer.disconnect();
    track.querySelectorAll('[data-auto-scroll-clone="1"]').forEach(node => node.remove());
    originals.forEach(card => box.appendChild(card));
    track.remove();
    box.classList.remove('hot-marquee');
    delete box._destroyAutoScroll;
  };
}
// ---------- 首页 ----------
function validHomeItems(items) {
  if (!Array.isArray(items)) return [];
  const seenIds = new Set();
  const seenTitles = new Set();
  const unique = [];
  for (const item of items) {
    if (!item || !/^[1-9][0-9]{0,15}$/.test(String(item.id || ""))) continue;
    const title = String(item.title || "").trim();
    if (!title) continue;
    // 去除空白、标点和符号后比较标题，兼容同片不同 ID 或标题格式差异。
    const normalizedTitle = title.toLocaleLowerCase().replace(/[\s\p{P}\p{S}]+/gu, "");
    const id = String(item.id);
    if (!normalizedTitle || seenIds.has(id) || seenTitles.has(normalizedTitle)) continue;
    seenIds.add(id);
    seenTitles.add(normalizedTitle);
    unique.push(item);
  }
  return unique;
}

function renderRecommendations(items) {
  const box = document.getElementById("guess-words");
  const section = document.getElementById("recommend-section");
  if (!box || !section) return;
  box.replaceChildren(...items.map(item => {
    const link = document.createElement("a");
    link.className = "recommend-card";
    link.dataset.id = String(item.id);
    link.href = detailUrl(item);
    link.title = item.title;
    const thumb = document.createElement("div");
    thumb.className = "recommend-poster";
    thumb.appendChild(createPosterImage(item));
    const info = document.createElement("div");
    info.className = "recommend-info";
    const title = document.createElement("div");
    title.className = "recommend-title";
    title.textContent = item.title;
    info.appendChild(title);
    link.append(thumb, info);
    return link;
  }));
  section.hidden = items.length === 0;
  box.dataset.empty = items.length === 0 ? "1" : "0";
}

async function loadRecommendations(options = {}) {
  const box = document.getElementById("guess-words");
  const section = document.getElementById("recommend-section");
  const button = document.getElementById("recommend-refresh");
  if (!box || !section) return;
  const manual = options.manual === true;
  if (manual && button) { button.disabled = true; button.textContent = "正在换一批…"; }
  try {
    const response = await fetch("api/index.php?route=recommend", { cache: "no-store" });
    if (!response.ok) throw new Error("recommend_unavailable");
    const data = await response.json();
    const items = validHomeItems(data.items);
    renderRecommendations(items);
    writeHomeCache(HOME_RECOMMEND_CACHE_KEY, items);
  } catch (_) {
    // 已有缓存时保持旧内容，不因后台刷新失败而清空首屏。
    if (!box.children.length) section.hidden = true;
  } finally {
    if (manual && button) { button.disabled = false; button.textContent = "换一批"; }
  }
}

async function loadHot() {
  const hotSection = document.getElementById("hot-section");
  if (!hotSection) return;
  try {
    const response = await fetch("api/index.php?route=hot", { cache: "no-store" });
    if (!response.ok) throw new Error("hot_unavailable");
    const data = await response.json();
    const items = validHomeItems(data.items);
    if (!items.length) return;
    renderPosterRow("hot-posters", items);
    hotSection.style.display = "";
    writeHomeCache(HOME_HOT_CACHE_KEY, items);
  } catch (_) {
    // 缓存内容已先展示；后台请求失败时不影响页面。
  }
}

function initHome() {
  const refresh = document.getElementById("recommend-refresh");
  if (refresh) refresh.addEventListener("click", () => loadRecommendations({manual:true}));

  const hotBox = document.getElementById("hot-posters");
  const recommendBox = document.getElementById("guess-words");
  const hasServerHot = !!(hotBox && hotBox.children.length);
  const hasServerRecommendations = !!(recommendBox && recommendBox.children.length);

  // 服务端 HTML 已提供首屏真实内容时，不再用缓存/API 覆盖造成重复请求和闪动。
  if (hasServerHot) initAutoScroll(hotBox);
  if (!hasServerRecommendations) {
    const cachedRecommendations = readHomeCache(HOME_RECOMMEND_CACHE_KEY);
    if (cachedRecommendations && cachedRecommendations.length) renderRecommendations(validHomeItems(cachedRecommendations));
  }
  if (!hasServerHot) {
    const cachedHot = readHomeCache(HOME_HOT_CACHE_KEY);
    if (cachedHot && cachedHot.length) {
      renderPosterRow("hot-posters", validHomeItems(cachedHot));
      const hotSection = document.getElementById("hot-section");
      if (hotSection) hotSection.style.display = "";
    }
  }

  // 服务端首屏优先；页面稳定后才静默刷新。
  if (hasServerHot || hasServerRecommendations) {
    window.setTimeout(() => {
      if (!document.hidden) {
        if (refresh && hasServerRecommendations) loadRecommendations();
        if (hasServerHot) loadHot();
      }
    }, 15000);
  } else {
    loadRecommendations();
    loadHot();
  }
}

// ---------- 搜索页 ----------
// 搜索使用 POST，验证码票据由后端二次校验。
let completedSearchToken = "";
async function fetchSearchResults(kw, captcha) {
  completedSearchToken = "";
  let response;
  try {
    response = await fetch("api/index.php?route=search", {
      method: "POST", credentials: "same-origin",
      headers: {"Content-Type": "application/json", "Accept": "application/json"},
      body: JSON.stringify({q: kw, captcha})
    });
  } catch (_) {
    throw new Error("无法连接本站搜索接口，请检查网络或 PHP API 服务");
  }
  let data;
  try {
    data = await response.json();
  } catch (_) {
    throw new Error("搜索接口返回了非 JSON 内容，请检查服务器 PHP 错误日志和 API 部署路径");
  }
  if (!response.ok) {
    const messages = {
      search_blocked: "该关键词不允许搜索。",
      verification_not_configured: "搜索验证服务尚未配置，请稍后再试",
      verification_required: "请先完成人机验证",
      verification_failed: "人机验证未通过，请重新验证",
      verification_unavailable: "人机验证服务暂时不可用，请稍后再试",
      content_not_configured: "影片搜索服务尚未配置",
      storage_unavailable: "本站文件存储目录不可用，请联系站点管理员",
      internal_error: "本站后端发生异常，请稍后再试",
      php_version_unsupported: "服务器 PHP 版本过低，无法运行搜索服务",
      content_unavailable: "影片搜索服务暂时不可用，请稍后再试",
      invalid_content_response: "影片搜索服务返回异常",
      rate_limited: "搜索过于频繁，请稍后再试",
      invalid_keyword: "请输入有效的剧名"
    };
    throw new Error(messages[data.error] || "搜索服务暂时不可用，请稍后再试");
  }
  if (!Array.isArray(data.items)) throw new Error("搜索结果格式异常");
  completedSearchToken = typeof data.handoff === "string" && /^[a-f0-9]{48}$/.test(data.handoff) ? data.handoff : "";
  return data.items;
}

// 按钮忙碌态：禁用并替换文案，避免重复提交
function setSubmitBusy(btn, busy, busyText) {
  if (!btn) return;
  btn.disabled = busy;
  if (busy) {
    btn.dataset.idleText = btn.textContent;
    btn.textContent = busyText || "验证中…";
  } else {
    btn.textContent = btn.dataset.idleText || "搜索";
  }
}

function bindSearchSubmit(form, input, setMsg, onSuccess, onStart) {
  let searching = false;
  window.addEventListener?.("pageshow", (event) => {
    searching = false;
    const button = form.querySelector(".search-btn");
    setSubmitBusy(button, false);
  });
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (searching) return;
    const kw = sanitizeKeyword(input ? input.value : "");
    if (!kw) { setMsg("请输入剧名后再搜索"); return; }
    if (input) input.value = kw;
    const btn = form.querySelector(".search-btn");
    searching = true;
    if (onStart) onStart();
    setMsg("");
    setSubmitBusy(btn, true);
    const animation = window.YSCatSearchAnimation;
    animation?.stage("正在准备验证");
    let keepTransition = false;
    try {
      const captcha = await requestCaptcha(btn);
      animation?.show(kw, "正在搜寻精彩内容");
      const radarStarted = performance.now();
      const items = await fetchSearchResults(kw, captcha);
      await new Promise(resolve => setTimeout(resolve, Math.max(0, 650 - (performance.now() - radarStarted))));
      animation?.stage("正在整理影片信息");
      keepTransition = (await onSuccess(kw, items)) === true;
    } catch (err) {
      animation?.hide();
      setMsg(err.message || "搜索失败，请稍后再试");
    } finally {
      // 首页即将跳转时保留遮罩，交给浏览器页面切换自然结束；
      // 搜索页原地刷新结果时则执行淡出。
      if (!keepTransition) animation?.hide();
      searching = false;
      setSubmitBusy(btn, false);
    }
  });
}

function initSearch() {
  const homeForm = document.getElementById("hero-search");
  if (homeForm) {
    const input = document.getElementById("hero-search-input");
    let msg = document.getElementById("home-search-msg");
    if (!msg) {
      msg = document.createElement("div");
      msg.id = "home-search-msg";
      msg.className = "search-msg";
      msg.setAttribute("role", "alert");
      homeForm.insertAdjacentElement("afterend", msg);
    }
    bindSearchSubmit(homeForm, input, (text) => { msg.textContent = text || ""; },
      async (kw, items) => {
        const animation = window.YSCatSearchAnimation;
        if (!items.length) {
          animation?.stage("没有找到相关内容");
          await new Promise(resolve => setTimeout(resolve, 420));
          msg.textContent = "没有找到与「" + kw + "」相关的内容，换个剧名试试";
          return false;
        }
        if (!completedSearchToken) throw new Error("搜索结果交接失败，请重试");
        animation?.stage("搜索完成，正在进入结果页面");
        // 留出短暂的视觉缓冲，让最后一个状态完整呈现，不再闪退。
        await new Promise(resolve => setTimeout(resolve, 220));
        window.location.assign("search.php?result=" + encodeURIComponent(completedSearchToken));
        return true;
      });
    return;
  }

  const form = document.getElementById("search-form");
  const input = document.getElementById("search-input");
  const grid = document.getElementById("result-grid");
  const countEl = document.getElementById("result-count");
  const emptyEl = document.getElementById("empty-state");
  const emptyText = document.getElementById("empty-text");
  const msgEl = document.getElementById("search-msg");
  if (!form || !grid) return;
  watchPosterImages(grid);
  let currentList = [];

  function setMsg(text) { if (msgEl) msgEl.textContent = text || ""; }
  function renderResults(list, kw) {
    currentList = list;
    if (emptyEl) emptyEl.style.display = list.length ? "none" : "block";
    grid.replaceChildren(...list.map(createSearchPosterCard));
    if (countEl) countEl.textContent = `“${kw}” 的搜索结果（${list.length} 条）`;
    if (emptyText) emptyText.textContent = `没有找到与「${kw}」相关的内容，换个剧名试试`;
  }
  bindSearchSubmit(form, input, setMsg, (kw, items) => {
    setMsg("");
    renderResults(items, kw);
  });

  grid.addEventListener("click", (event) => {
    const card = event.target.closest(".poster-card");
    if (!card) return;
    const item = currentList.find((it) => String(it.id) === String(card.dataset.id));
    if (item) pushRecent(item);
  });

  // Direct visits and arbitrary URL parameters never trigger an API request.
}

// ---------- 自有详情页（无选集） ----------
function renderDetailItem(item, id) {
  const poster = document.getElementById("detail-poster");
  const pic = safeImageURL(item.pic);
  poster.replaceChildren();
  watchPosterImages(poster);
  poster.append(createPosterImage(item));

  const backdrop = document.getElementById("detail-backdrop");
  if (backdrop && pic) backdrop.style.backgroundImage = `url("${pic.replace(/["\\\\]/g, "")}")`;
  document.getElementById("detail-title").textContent = item.title || "未命名影片";
  const facts = document.getElementById("detail-facts");
  if (facts) {
    facts.replaceChildren();
    const labels = {director:"导演",year:"年份",area:"地区",language:"语言",type:"类型",remarks:"状态",duration:"时长",update:"更新"};
    Object.entries(labels).forEach(([key,label]) => {
      if (!item[key]) return;
      const row = document.createElement("div"), name = document.createElement("span"), value = document.createElement("strong");
      row.className = "detail-fact"; row.dataset.detailMeta = key;
      name.textContent = label; value.textContent = item[key]; row.append(name,value); facts.append(row);
    });
  }
  if (facts) {
    const castRow = document.createElement("div");
    castRow.className = "detail-fact detail-fact-cast";
    const label = document.createElement("span"), value = document.createElement("strong");
    label.textContent = "主演"; value.id = "detail-cast"; value.textContent = item.cast || "暂无演职员信息";
    castRow.append(label, value); facts.append(castRow);
  }
  document.getElementById("detail-desc").textContent = item.desc || "暂无简介。";

  const canonicalMeta = document.querySelector('link[rel="canonical"]');
  const canonicalUrl = new URL("detail.php", location.href);
  canonicalUrl.search = "";
  canonicalUrl.searchParams.set("id", id);
  const canonicalHref = canonicalUrl.href;
  const description = String(item.desc || `${item.title} - 影视猫影片详情`).replace(/\s+/g, " ").trim().slice(0, 180);
  document.title = `${item.title} - 影视猫`;
  const descriptionMeta = document.querySelector('meta[name="description"]');
  if (descriptionMeta) descriptionMeta.content = description;
  if (canonicalMeta) canonicalMeta.href = canonicalHref;
  const robotsMeta = document.querySelector('meta[name="robots"]');
  if (robotsMeta) robotsMeta.content = "index,follow,max-image-preview:large,max-snippet:-1";
  const ogTitle = document.querySelector('meta[property="og:title"]');
  if (ogTitle) ogTitle.content = document.title;
  const ogDescription = document.querySelector('meta[property="og:description"]');
  if (ogDescription) ogDescription.content = description;
  const ogUrl = document.querySelector('meta[property="og:url"]');
  if (ogUrl) ogUrl.content = canonicalHref;
  if (pic) {
    let ogImage = document.querySelector('meta[property="og:image"]');
    if (!ogImage) {
      ogImage = document.createElement("meta");
      ogImage.setAttribute("property", "og:image");
      document.head.appendChild(ogImage);
    }
    ogImage.content = pic;
  }
  let structuredData = document.getElementById("detail-structured-data");
  if (!structuredData) {
    structuredData = document.createElement("script");
    structuredData.id = "detail-structured-data";
    structuredData.type = "application/ld+json";
    document.head.appendChild(structuredData);
  }
  const schema = {"@context":"https://schema.org","@type":"CreativeWork","name":item.title,"description":description,"url":canonicalHref,"inLanguage":"zh-CN"};
  if (pic) schema.image = pic;
  structuredData.textContent = JSON.stringify(schema);

  document.getElementById("detail-play").href = mainSiteDetailUrl(item);
  pushRecent(item);
}

async function initDetail() {
  const root = document.getElementById("detail-root");
  const emptyEl = document.getElementById("detail-empty");
  if (!root) return;

  const id = getQueryParam("id");
  if (!/^[1-9]\d{0,15}$/.test(id)) {
    root.style.display = "none";
    emptyEl.style.display = "block";
    const robots = document.querySelector('meta[name="robots"]');
    if (robots) robots.content = "noindex,follow";
    return;
  }

  // PHP 已经输出完整影片资料时，直接使用 HTML，不再重复请求详情 API。
  if (root.dataset.serverRendered === "1") {
    root.removeAttribute("aria-busy");
    return;
  }

  let handoff = null;
  try {
    const raw = sessionStorage.getItem(DETAIL_HANDOFF_PREFIX + id);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (String(parsed.id) === id && typeof parsed.title === "string" && parsed.title.trim()) handoff = parsed;
      sessionStorage.removeItem(DETAIL_HANDOFF_PREFIX + id);
    }
  } catch (_) {}
  const cached = handoff || loadRecent().find(it => String(it.id) === id && typeof it.title === "string" && it.title);
  let status = document.getElementById("detail-loading-status");
  if (!status) {
    status = document.createElement("p");
    status.id = "detail-loading-status";
    status.className = "detail-loading-status";
    status.setAttribute("role", "status");
    const breadcrumb = root.querySelector(".detail-breadcrumb");
    if (breadcrumb) breadcrumb.after(status);
  }
  if (cached) {
    renderDetailItem(cached, id);
    status.hidden = true;
    status.textContent = "";
    root.removeAttribute("aria-busy");
    // Handoff data may contain only search fields; always hydrate full metadata.
  } else {
    status.textContent = "正在连接内容源，获取影片资料…";
    status.hidden = false;
    root.setAttribute("aria-busy", "true");
  }

  try {
    const response = await fetch("api/index.php?route=detail&id=" + encodeURIComponent(id), {
      cache: "no-store",
      headers: {"Accept":"application/json"}
    });
    if (!response.ok) throw new Error(response.status === 404 ? "not_found" : "detail_unavailable");
    const payload = await response.json();
    const item = payload && payload.item;
    if (!item || String(item.id) !== id || typeof item.title !== "string" || !item.title.trim()) {
      throw new Error("invalid_detail");
    }
    renderDetailItem(item, id);
    status.hidden = true;
    status.textContent = "";
    root.removeAttribute("aria-busy");
  } catch (error) {
    root.removeAttribute("aria-busy");
    if (cached) {
      status.hidden = true;
      status.textContent = "";
    } else {
      root.style.display = "none";
      emptyEl.style.display = "block";
      emptyEl.lastElementChild.textContent = error && error.message === "not_found"
        ? "未找到该内容，请返回首页重新搜索"
        : "详情暂时无法加载，请稍后重试。";
      const robots = document.querySelector('meta[name="robots"]');
      if (robots) robots.content = "noindex,follow";
    }
  }
}

// Movie-card navigation: give immediate visual feedback, then open the detail page.
const DETAIL_HANDOFF_PREFIX = "yscat_detail_handoff_";
document.addEventListener("click", async event => {
  const card = event.target.closest && event.target.closest("a.poster-card[data-id], a.recommend-card[data-id]");
  if (!card || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (card.target && card.target !== "_self")) return;
  const id = String(card.dataset.id || "");
  if (!/^[1-9][0-9]{0,15}$/.test(id)) return;
  event.preventDefault();
  if (card.dataset.detailPending === "1") return;
  card.dataset.detailPending = "1";
  card.classList.add("is-opening-detail");
  card.setAttribute("aria-busy", "true");
  let notice = card.querySelector(".detail-entry-status");
  if (!notice) {
    notice = document.createElement("span");
    notice.className = "detail-entry-status";
    notice.setAttribute("role", "status");
    card.appendChild(notice);
  }
  const title = card.querySelector(".title, .recommend-title")?.textContent?.trim() || card.getAttribute("title")?.trim() || "影片";
  const animation = window.YSCatSearchAnimation;
  const started = performance.now();
  animation?.show(title, "正在获取影片资料");
  const waitForRadar = () => new Promise(resolve => setTimeout(resolve, Math.max(0, 650 - (performance.now() - started))));
  const serverRendered = card.dataset.serverDetail === "1";
  notice.textContent = serverRendered ? "正在打开详情…" : "正在获取影片资料…";
  // Server-rendered cards need no extra API round-trip; retain the animation briefly.
  if (serverRendered) {
    await waitForRadar();
    window.location.assign(card.href);
    return;
  }
  try {
    const response = await fetch("api/index.php?route=detail&id=" + encodeURIComponent(id), {cache:"no-store", headers:{"Accept":"application/json"}});
    if (!response.ok) throw new Error("detail_unavailable");
    const payload = await response.json();
    const item = payload && payload.item;
    if (!item || String(item.id) !== id || typeof item.title !== "string" || !item.title.trim()) throw new Error("invalid_detail");
    try { sessionStorage.setItem(DETAIL_HANDOFF_PREFIX + id, JSON.stringify(item)); } catch (_) {}
    pushRecent(item);
    await waitForRadar();
    window.location.assign(card.href);
  } catch (_) {
    animation?.hide();
    notice.textContent = "影片资料获取失败，请点击重试";
    card.classList.remove("is-opening-detail");
    card.removeAttribute("aria-busy");
    delete card.dataset.detailPending;
  }
});

// Count actual movie-card clicks on the server, not local browser history.
document.addEventListener("click", event => {
  const card = event.target.closest && event.target.closest("a.poster-card[data-id], a.recommend-chip[data-id]");
  if (!card) return;
  const id = card.dataset.id;
  if (!/^[1-9][0-9]{0,15}$/.test(id)) return;
  const payload = JSON.stringify({id});
  if (navigator.sendBeacon) {
    if (navigator.sendBeacon("api/index.php?route=movie-click", new Blob([payload], {type:"application/json"}))) return;
  }
  fetch("api/index.php?route=movie-click", {method:"POST", headers:{"Content-Type":"application/json"}, body:payload, keepalive:true}).catch(() => {});
}, true);

document.addEventListener("DOMContentLoaded", () => {
  if (document.getElementById("hot-posters")) initHome();
  if (document.getElementById("hero-search") || document.getElementById("search-form")) initSearch();
  if (document.getElementById("detail-root")) initDetail();
});

document.addEventListener("DOMContentLoaded",()=>{
 const desc=document.getElementById("detail-desc"),btn=document.querySelector(".detail-expand");
 if(!desc||!btn)return;
 let expanded=false;
 const refresh=()=>{if(!desc.textContent.trim())return;desc.classList.remove("is-collapsed");btn.hidden=true;if(!expanded&&desc.scrollHeight>desc.clientHeight+1){desc.classList.add("is-collapsed");btn.hidden=false;}};
 btn.addEventListener("click",()=>{expanded=!expanded;desc.classList.toggle("is-collapsed",!expanded);btn.textContent=expanded?"收起":"展开全部";btn.setAttribute("aria-expanded",String(expanded));});
 new MutationObserver(()=>{expanded=false;btn.textContent="展开全部";btn.setAttribute("aria-expanded","false");refresh();}).observe(desc,{childList:true,characterData:true,subtree:true});
 const ro=new ResizeObserver(refresh);ro.observe(desc.parentElement);refresh();
});

