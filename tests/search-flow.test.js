const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");

const source = fs.readFileSync("assets/js/app.js", "utf8");

async function bootPage(kind, initialStorage = null, search = "") {
  const handlers = {};
  const values = new Map();
  if (initialStorage !== null) values.set("yscat_pending_search", initialStorage);
  const session = {
    getItem: key => values.has(key) ? values.get(key) : null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: key => values.delete(key)
  };
  const location = {search, assigned: "", assign(path) { this.assigned = path; }};
  const input = {
    value: kind === "home" ? "  庆余年  " : "",
    focused: false,
    focus() { this.focused = true; },
    setCustomValidity() {},
    reportValidity() {},
    addEventListener() {}
  };
  const form = {
    listeners: {},
    addEventListener(name, fn) { this.listeners[name] = fn; },
    querySelector(selector) {
      if (selector === 'input[name="q"]') return input;
      return null;
    },
    requestSubmit() {
      this.submitted = true;
      this.pending = this.listeners.submit({preventDefault() {}});
    }
  };
  const grid = {addEventListener() {}, innerHTML: "", replaceChildren() {}};
  const empty = {style: {}};
  const count = {textContent: ""};
  const emptyText = {textContent: ""};
  const msg = {textContent: ""};
  const panel = {hidden: true};
  const active = new Set();
  const recent = {addEventListener() {}};
  const document = {
    head: {appendChild() {}},
    body: {classList:{add(value){active.add(value);}}},
    createElement() { return {addEventListener() {}, remove() {}}; },
    addEventListener(name, fn) { handlers[name] = fn; },
    getElementById(id) {
      if (kind === "home") {
        if (id === "recent-posters") return recent;
        if (id === "hero-search") return form;
        if (id === "hero-search-input") return input;
      }
      const map = {
        "search-form": form,
        "search-results-panel": panel,
        "search-input": input,
        "result-grid": grid,
        "result-count": count,
        "empty-state": empty,
        "empty-text": emptyText,
        "search-msg": msg
      };
      return map[id] || null;
    },
    querySelector() { return null; }
  };
  const fetchCalls = [];
  const context = {
    document, location, sessionStorage: session,
    localStorage: {getItem() { return null; }, setItem() {}},
    URL, URLSearchParams, console, setTimeout, clearTimeout,
    requestAnimationFrame() { return 1; }, cancelAnimationFrame() {},
    ResizeObserver: class { observe() {} },
    fetch: async (url, options = {}) => {
      fetchCalls.push({url, options});
      if (String(url).includes("route=search/config")) {
        return {ok:true,status:200,json:async () => ({enabled:false})};
      }
      if (String(url).includes("route=search")) {
        return {ok:true,status:200,json:async () => ({items:[{id:"123",title:"测试影片",pic:"https://example.test/poster.jpg",rate:"8.1",cast:"",desc:""}]})};
      }
      throw new Error("unexpected fetch in handoff test: " + url);
    }
  };
  vm.runInNewContext(source, context, {filename: "app.js"});
  handlers.DOMContentLoaded();
  return {form, input, location, session, values, fetchCalls, grid, count, panel, active};
}

(async () => {
// Homepage starts the API request immediately and never navigates.
{
  const page = await bootPage("home");
  let prevented = false;
  const pending = page.form.listeners.submit({preventDefault() { prevented = true; }});
  assert.equal(prevented, true);
  assert.equal(page.location.assigned, "");
  assert.equal(page.panel.hidden, false);
  assert.equal(page.active.has("home-search-active"), true);
  await pending;
  assert.equal(page.fetchCalls.length, 2);
  assert.ok(page.fetchCalls[0].url.endsWith("route=search/config"));
  assert.match(page.fetchCalls[1].url, /route=search$/);
  assert.equal(page.fetchCalls[1].options.method, "POST");
  assert.equal(JSON.parse(page.fetchCalls[1].options.body).q, "庆余年");
  assert.match(page.grid.innerHTML, /测试影片/);
  assert.match(page.grid.innerHTML, /https:\/\/example\.test\/poster\.jpg/);
  assert.match(page.count.textContent, /1 条/);
}

// Search page also searches in place after an explicit submit.
{
  const page = await bootPage("search");
  page.input.value = "庆余年";
  const pending = page.form.listeners.submit({preventDefault() {}});
  await pending;
  assert.equal(page.location.assigned, "");
  assert.equal(page.fetchCalls.length, 2);
  assert.match(page.grid.innerHTML, /测试影片/);
}

// An arbitrary URL query parameter is ignored and cannot trigger a search.
{
  const page = await bootPage("search", null, "?q=任意关键词");
  assert.equal(page.form.submitted, undefined);
  assert.equal(page.input.value, "");
  assert.equal(page.fetchCalls.length, 0);
}

process.stdout.write("Inline search tests passed.\n");
})().catch(error => { console.error(error); process.exitCode = 1; });
