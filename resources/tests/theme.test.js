import assert from "node:assert/strict";
import { test } from "vitest";

import {
  addThemeToDebugUrl,
  bindThemeToggle,
  normalizeTheme,
  preserveThemeInLinks,
  readStoredTheme,
  readThemeCookie,
  themeToggleLabel,
  writeTheme,
} from "../src/core/theme.js";

function installBrowserGlobals() {
  const values = new Map();

  globalThis.window = {
    location: new URL("https://example.test/debug/default/view?tag=1"),
    localStorage: {
      getItem(key) {
        return values.get(key) ?? null;
      },
      setItem(key, value) {
        values.set(key, value);
      },
    },
  };
  globalThis.localStorage = window.localStorage;
  globalThis.document = { cookie: "", querySelector: () => null };
}

/** Declares `baseUrl` as the debugger base on a hand-rolled page root. */
function declareDebugBase(baseUrl) {
  document.querySelector = (selector) =>
    selector === "[data-yii-debug-base-url]"
      ? {
          getAttribute: (name) =>
            name === "data-yii-debug-base-url" ? baseUrl : null,
        }
      : null;
}

test("normalizeTheme accepts explicit aliases without matching modifier classes", () => {
  assert.equal(normalizeTheme("night"), "dark");
  assert.equal(normalizeTheme("LIGHT"), "light");
  assert.equal(normalizeTheme("dark:bg-slate-900"), null);
  assert.equal(normalizeTheme("light dark"), null);
});

test("themeToggleLabel describes the action for the current theme", () => {
  assert.equal(themeToggleLabel("dark"), "Switch to light theme");
  assert.equal(themeToggleLabel("light"), "Switch to dark theme");
  assert.equal(themeToggleLabel(null), "Switch to dark theme");
});

test("bindThemeToggle synchronizes accessible state before and after a click", () => {
  installBrowserGlobals();

  function element(attributes = {}) {
    const values = new Map(Object.entries(attributes));
    const listeners = new Map();

    return {
      innerHTML: "",
      addEventListener(type, listener) {
        listeners.set(type, listener);
      },
      click() {
        listeners.get("click")();
      },
      getAttribute(name) {
        return values.get(name) ?? null;
      },
      setAttribute(name, value) {
        values.set(name, value);
      },
    };
  }

  const root = element({ "data-yii-debug-theme": "dark" });
  const icon = element();
  const button = element({
    "data-icon-moon": "<svg>moon</svg>",
    "data-icon-sun": "<svg>sun</svg>",
  });
  const themes = [];

  button.querySelector = () => icon;
  document.documentElement = root;
  document.querySelectorAll = () => [];

  bindThemeToggle(button, (theme) => themes.push(theme));

  assert.equal(button.getAttribute("aria-label"), "Switch to light theme");
  assert.equal(button.getAttribute("aria-pressed"), "true");
  assert.equal(button.getAttribute("title"), "Switch to light theme");
  assert.equal(button.getAttribute("data-current-theme"), "dark");
  assert.equal(icon.innerHTML, "<svg>sun</svg>");

  button.click();

  assert.equal(root.getAttribute("data-yii-debug-theme"), "light");
  assert.equal(button.getAttribute("aria-label"), "Switch to dark theme");
  assert.equal(button.getAttribute("aria-pressed"), "false");
  assert.equal(button.getAttribute("title"), "Switch to dark theme");
  assert.equal(button.getAttribute("data-current-theme"), "light");
  assert.equal(icon.innerHTML, "<svg>moon</svg>");
  assert.deepEqual(themes, ["light"]);
});

test("addThemeToDebugUrl updates same-origin debug routes only", () => {
  installBrowserGlobals();

  assert.equal(
    addThemeToDebugUrl("/debug/default/view?tag=2", "dark"),
    "https://example.test/debug/default/view?tag=2&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/debug", "dark"),
    "https://example.test/debug?yii_debug_theme=dark",
  );
  assert.equal(addThemeToDebugUrl("/site/index", "dark"), "/site/index");
  assert.equal(
    addThemeToDebugUrl("https://external.test/debug/default/view", "dark"),
    "https://external.test/debug/default/view",
  );
});

test("a declared custom route prefix replaces the debug path heuristic", () => {
  installBrowserGlobals();
  declareDebugBase("/_profiler");

  assert.equal(
    addThemeToDebugUrl("/_profiler/view?tag=2", "dark"),
    "https://example.test/_profiler/view?tag=2&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/_profiler", "dark"),
    "https://example.test/_profiler?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/_profilers/view", "dark"),
    "/_profilers/view",
  );
  assert.equal(
    addThemeToDebugUrl("/debug/default/view", "dark"),
    "/debug/default/view",
  );
  assert.equal(
    addThemeToDebugUrl("https://external.test/_profiler/view", "dark"),
    "https://external.test/_profiler/view",
  );
});

test("a declared subfolder base matches whole path segments only", () => {
  installBrowserGlobals();
  declareDebugBase("/api/debug");

  assert.equal(
    addThemeToDebugUrl("/api/debug/view?tag=2", "dark"),
    "https://example.test/api/debug/view?tag=2&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/api/debug", "dark"),
    "https://example.test/api/debug?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/api/debugger/view", "dark"),
    "/api/debugger/view",
  );
  assert.equal(addThemeToDebugUrl("/api", "dark"), "/api");
  assert.equal(addThemeToDebugUrl("/debug/view", "dark"), "/debug/view");
});

test("a declared base with a trailing slash matches its bare path too", () => {
  installBrowserGlobals();
  declareDebugBase("https://example.test/_profiler/");

  assert.equal(
    addThemeToDebugUrl("/_profiler", "dark"),
    "https://example.test/_profiler?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/_profiler/view", "dark"),
    "https://example.test/_profiler/view?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/_profilerx/view", "dark"),
    "/_profilerx/view",
  );
});

test("a declared root base matches every same-origin path", () => {
  installBrowserGlobals();
  declareDebugBase("/");

  assert.equal(
    addThemeToDebugUrl("/", "dark"),
    "https://example.test/?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/site/index", "dark"),
    "https://example.test/site/index?yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("https://external.test/site/index", "dark"),
    "https://external.test/site/index",
  );
});

test("a declared query-routed base matches its route and child routes only", () => {
  installBrowserGlobals();
  declareDebugBase("/index.php?r=tools%2Finspector");

  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector%2Fview&tag=x", "dark"),
    "https://example.test/index.php?r=tools%2Finspector%2Fview&tag=x&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools/inspector/db", "dark"),
    "https://example.test/index.php?r=tools%2Finspector%2Fdb&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector", "dark"),
    "https://example.test/index.php?r=tools%2Finspector&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=site%2Findex", "dark"),
    "/index.php?r=site%2Findex",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspectors%2Fview", "dark"),
    "/index.php?r=tools%2Finspectors%2Fview",
  );
  assert.equal(addThemeToDebugUrl("/index.php", "dark"), "/index.php");
  assert.equal(
    addThemeToDebugUrl("/other.php?r=tools%2Finspector", "dark"),
    "/other.php?r=tools%2Finspector",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=debug%2Fdefault%2Fview", "dark"),
    "/index.php?r=debug%2Fdefault%2Fview",
  );
});

test("a declared query-routed base with a trailing slash matches its bare route and child routes", () => {
  installBrowserGlobals();
  declareDebugBase("/index.php?r=tools%2Finspector%2F");

  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector%2Fview&tag=x", "dark"),
    "https://example.test/index.php?r=tools%2Finspector%2Fview&tag=x&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector", "dark"),
    "https://example.test/index.php?r=tools%2Finspector&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector%2F", "dark"),
    "https://example.test/index.php?r=tools%2Finspector%2F&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspectors%2Fview", "dark"),
    "/index.php?r=tools%2Finspectors%2Fview",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector2", "dark"),
    "/index.php?r=tools%2Finspector2",
  );
});

test("a declared query-routed base ignores several trailing slashes and keeps the segment boundary", () => {
  installBrowserGlobals();
  declareDebugBase("/index.php?r=tools%2Finspector%2F%2F%2F");

  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector%2Fview", "dark"),
    "https://example.test/index.php?r=tools%2Finspector%2Fview&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector", "dark"),
    "https://example.test/index.php?r=tools%2Finspector&yii_debug_theme=dark",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspectors%2Fview", "dark"),
    "/index.php?r=tools%2Finspectors%2Fview",
  );
  assert.equal(
    addThemeToDebugUrl("/index.php?r=tools%2Finspector2", "dark"),
    "/index.php?r=tools%2Finspector2",
  );
});

test("an unusable declared base falls back to the debug path heuristic", () => {
  ["https://external.test/_profiler", "https://[bad", ""].forEach((base) => {
    installBrowserGlobals();
    declareDebugBase(base);

    assert.equal(
      addThemeToDebugUrl("/debug/view", "dark"),
      "https://example.test/debug/view?yii_debug_theme=dark",
    );
    assert.equal(
      addThemeToDebugUrl("/_profiler/view", "dark"),
      "/_profiler/view",
    );
  });
});

test("GET forms under a declared base receive the theme input only for debugger actions", () => {
  installBrowserGlobals();
  declareDebugBase("/_profiler");

  function form(action) {
    const values = new Map([
      ["action", action],
      ["method", "get"],
    ]);
    const appended = [];

    return {
      appended,
      appendChild(input) {
        appended.push(input);
      },
      getAttribute(name) {
        return values.get(name) ?? null;
      },
      querySelector() {
        return null;
      },
      setAttribute(name, value) {
        values.set(name, value);
      },
    };
  }

  const debugForm = form("/_profiler/db");
  const legacyForm = form("/debug/db");

  document.querySelectorAll = (selector) =>
    selector === "a[href]" ? [] : [debugForm, legacyForm];
  document.createElement = () => ({});

  preserveThemeInLinks("dark");

  assert.equal(
    debugForm.getAttribute("action"),
    "https://example.test/_profiler/db?yii_debug_theme=dark",
  );
  assert.deepEqual(debugForm.appended, [
    { name: "yii_debug_theme", type: "hidden", value: "dark" },
  ]);
  assert.equal(legacyForm.getAttribute("action"), "/debug/db");
  assert.deepEqual(legacyForm.appended, []);
});

test("preserveThemeInLinks restamps navigation with the latest theme", () => {
  installBrowserGlobals();

  function element(attributes) {
    const values = new Map(Object.entries(attributes));

    return {
      getAttribute(name) {
        return values.get(name) ?? null;
      },
      setAttribute(name, value) {
        values.set(name, value);
      },
    };
  }

  const debugLink = element({ href: "/debug/view?tag=request-1" });
  const externalLink = element({ href: "https://external.test/debug/view" });
  const hashLink = element({ href: "#top" });
  const scriptLink = element({ href: "javascript:void(0)" });
  const emptyLink = element({ href: null });
  const bareForm = element({});
  let bareInput = null;

  bareForm.querySelector = () => bareInput;
  bareForm.appendChild = (input) => {
    bareInput = input;
  };
  const getForm = element({ action: "/debug/search", method: "get" });
  const postForm = element({ action: "/debug/update", method: "post" });
  const siteGetForm = element({ action: "/site/search", method: "get" });
  const externalGetForm = element({
    action: "https://external.test/debug/search",
    method: "get",
  });
  let themeInput = null;

  getForm.querySelector = () => themeInput;
  getForm.appendChild = (input) => {
    themeInput = input;
  };
  postForm.querySelector = () => null;
  postForm.appendChild = () => {
    assert.fail("POST forms must not receive a query parameter input.");
  };
  [siteGetForm, externalGetForm].forEach((form) => {
    form.querySelector = () => null;
    form.appendChild = () => {
      assert.fail("Unrelated GET forms must not receive a debug theme input.");
    };
  });

  document.querySelectorAll = (selector) =>
    selector === "a[href]"
      ? [debugLink, externalLink, hashLink, scriptLink, emptyLink]
      : [getForm, postForm, siteGetForm, externalGetForm, bareForm];
  document.createElement = () => ({});

  preserveThemeInLinks("dark");
  preserveThemeInLinks("light");

  assert.equal(
    debugLink.getAttribute("href"),
    "https://example.test/debug/view?tag=request-1&yii_debug_theme=light",
  );
  assert.equal(
    externalLink.getAttribute("href"),
    "https://external.test/debug/view",
  );
  assert.equal(
    getForm.getAttribute("action"),
    "https://example.test/debug/search?yii_debug_theme=light",
  );
  assert.equal(
    postForm.getAttribute("action"),
    "https://example.test/debug/update?yii_debug_theme=light",
  );
  assert.equal(siteGetForm.getAttribute("action"), "/site/search");
  assert.equal(
    externalGetForm.getAttribute("action"),
    "https://external.test/debug/search",
  );
  assert.equal(themeInput.type, "hidden");
  assert.equal(themeInput.name, "yii_debug_theme");
  assert.equal(themeInput.value, "light");
  assert.equal(hashLink.getAttribute("href"), "#top");
  assert.equal(scriptLink.getAttribute("href"), "javascript:void(0)");
  assert.equal(emptyLink.getAttribute("href"), null);
  assert.equal(
    bareForm.getAttribute("action"),
    "https://example.test/debug/default/view?tag=1&yii_debug_theme=light",
  );
  assert.equal(bareInput.value, "light");
});

test("writeTheme persists the normalized theme", () => {
  installBrowserGlobals();

  writeTheme("night");

  assert.equal(readStoredTheme(), "dark");
  assert.match(document.cookie, /^yii-debug-toolbar-theme=dark;/);
});

test("theme cookies parse defensively and invalid writes are ignored", () => {
  installBrowserGlobals();

  assert.equal(readThemeCookie(), null);

  document.cookie = "other=1; yii-debug-toolbar-theme=dark";
  assert.equal(readThemeCookie(), "dark");

  document.cookie = "yii-debug-toolbar-theme=%E0%A4%A";
  assert.equal(readThemeCookie(), null);

  writeTheme("not-a-theme");
  assert.equal(readStoredTheme(), null);
});

test("theme reads and writes survive blocked or missing storage backends", () => {
  installBrowserGlobals();

  const blocked = {
    getItem() {
      throw new Error("blocked");
    },
    setItem() {
      throw new Error("blocked");
    },
  };

  globalThis.localStorage = blocked;
  window.localStorage = blocked;
  assert.equal(readStoredTheme(), null);
  writeTheme("dark");

  installBrowserGlobals();
  Object.defineProperty(globalThis.document, "cookie", {
    get() {
      return "";
    },
    set() {
      throw new Error("blocked");
    },
  });
  writeTheme("dark");
  assert.equal(readStoredTheme(), "dark");

  delete window.localStorage;
  assert.equal(readStoredTheme(), null);

  assert.equal(addThemeToDebugUrl("https://[bad", "dark"), "https://[bad");
  assert.equal(addThemeToDebugUrl("/debug", "sparkle"), "/debug");
});

test("theme toggle handles missing icons, callbacks, and repeated toggles", () => {
  installBrowserGlobals();

  assert.equal(bindThemeToggle(null), undefined);

  const listeners = new Map();
  const rootValues = new Map();
  const root = {
    getAttribute(name) {
      return rootValues.get(name) ?? null;
    },
    setAttribute(name, value) {
      rootValues.set(name, value);
    },
  };
  const buttonValues = new Map();
  const button = {
    addEventListener(type, listener) {
      listeners.set(type, listener);
    },
    getAttribute(name) {
      return buttonValues.get(name) ?? null;
    },
    querySelector() {
      return null;
    },
    setAttribute(name, value) {
      buttonValues.set(name, value);
    },
  };

  document.documentElement = root;
  document.querySelectorAll = () => [];

  bindThemeToggle(button);

  assert.equal(button.getAttribute("aria-pressed"), "false");

  listeners.get("click")();
  assert.equal(rootValues.get("data-yii-debug-theme"), "dark");
  assert.equal(button.getAttribute("aria-pressed"), "true");

  listeners.get("click")();
  assert.equal(rootValues.get("data-yii-debug-theme"), "light");
});
