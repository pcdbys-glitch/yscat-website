(() => {
  "use strict";
  let overlay, heading, keywordNode, status, hideTimer = 0;
  function ensure() {
    if (overlay) return;
    overlay = document.createElement("section");
    overlay.className = "search-transition";
    overlay.hidden = true;
    overlay.setAttribute("role", "status");
    overlay.setAttribute("aria-live", "polite");
    overlay.innerHTML = `<div class="search-transition-content">
      <div class="search-radar" aria-hidden="true">
        <i></i><i></i><i></i><i></i><b></b>
        <svg viewBox="0 0 48 48"><circle cx="21" cy="21" r="12"/><path d="M30 30l11 11"/></svg>
      </div>
      <h2></h2><p class="search-transition-keyword"></p>
      <div class="search-transition-dots" aria-hidden="true"><i></i><i></i><i></i></div>
      <p class="search-transition-status"></p>
    </div>`;
    document.body.appendChild(overlay);
    heading = overlay.querySelector("h2");
    keywordNode = overlay.querySelector(".search-transition-keyword");
    status = overlay.querySelector(".search-transition-status");
  }
  window.YSCatSearchAnimation = {
    show(keyword, message) {
      ensure();
      clearTimeout(hideTimer);
      overlay.hidden = false;
      overlay.classList.remove("is-hiding");
      keywordNode.textContent = "“" + keyword + "”";
      this.stage(message);
      requestAnimationFrame(() => { if (!overlay.hidden && !overlay.classList.contains("is-hiding")) overlay.classList.add("is-visible"); });
    },
    stage(message) {
      if (!overlay) return;
      heading.textContent = message;
      status.textContent = message === "正在搜寻精彩内容" ? "正在匹配影片信息与海报" : "请稍候";
    },
    reset() {
      clearTimeout(hideTimer);
      if (!overlay) return;
      overlay.hidden = true;
      overlay.classList.remove("is-visible", "is-hiding");
    },
    hide() {
      if (!overlay) return;
      clearTimeout(hideTimer);
      overlay.classList.remove("is-visible");
      overlay.classList.add("is-hiding");
      hideTimer = window.setTimeout(() => {
        overlay.hidden = true;
        overlay.classList.remove("is-hiding");
      }, 340);
    }
  };
  window.addEventListener?.("pagehide", () => window.YSCatSearchAnimation.reset());
  window.addEventListener?.("pageshow", () => window.YSCatSearchAnimation.reset());
})();
