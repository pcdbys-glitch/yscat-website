const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");

const source = fs.readFileSync("assets/js/app.js", "utf8");

function bootPage(kind, initialStorage = null, search = "") {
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
    requestSubmit() { this.submitted = true; }
  };
  const grid = {addEventListener() {}, innerHTML: "", replaceChildren() {}};
  const empty = {style: {}};
  const count = {textContent: ""};
  const emptyText = {textContent: ""};
  const msg = {textContent: ""};
  const recent = {addEventListener() {}};
  const document = {
    head: {appendChild() {}},
    createElement() { return {addEventListener() {}, remove() {}}; },
    addEventListener(name, fn) { handlers[name] = fn; },
    getElementById(id) {
      if (kind === "home") {
        if (id === "recent-posters") return recent;
        if (id === "hero-search") return form;
        return null;
      }
      const map = {
        "search-form": form,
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
  const context = {
    document, location, sessionStorage: session,
    localStorage: {getItem() { return null; }, setItem() {}},
    URL, URLSearchParams, console, setTimeout, clearTimeout,
    requestAnimationFrame() { return 1; }, cancelAnimationFrame() {},
    ResizeObserver: class { observe() {} },
    fetch: async () => { throw new Error("unexpected fetch in handoff test"); }
  };
  vm.runInNewContext(source, context, {filename: "app.js"});
  handlers.DOMContentLoaded();
  return {form, input, location, session, values};
}

// Homepage submission stores a cleaned keyword and navigates without a query string.
{
  const page = bootPage("home");
  let prevented = false;
  page.form.listeners.submit({preventDefault() { prevented = true; }});
  assert.equal(prevented, true);
  assert.equal(page.values.get("yscat_pending_search"), "庆余年");
  assert.equal(page.location.assigned, "search.html");
}

// Search page consumes the one-time value and triggers its normal submit handler.
{
  const page = bootPage("search", "庆余年");
  assert.equal(page.input.value, "庆余年");
  assert.equal(page.form.submitted, true);
  assert.equal(page.values.has("yscat_pending_search"), false);
}

// An arbitrary URL query parameter is ignored and cannot trigger a search.
{
  const page = bootPage("search", null, "?q=任意关键词");
  assert.equal(page.form.submitted, undefined);
  assert.equal(page.input.value, "");
}

process.stdout.write("Search handoff tests passed.\\n");
