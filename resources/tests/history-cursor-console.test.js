import assert from "node:assert/strict";
import { test } from "vitest";

var scrolls = [];
var mediaQueries = [];
var reducedMotion = true;
var clickHandler = null;

function classList() {
  var classes = new Set();

  return {
    add(name) {
      classes.add(name);
    },
    contains(name) {
      return classes.has(name);
    },
    remove(name) {
      classes.delete(name);
    },
    toggle(name, force) {
      if (force) {
        classes.add(name);
      } else {
        classes.delete(name);
      }
    },
  };
}

function row(attributes) {
  return {
    attributes,
    classList: classList(),
    rect: { top: 900, bottom: 940, height: 40 },
    getAttribute(name) {
      return this.attributes[name] ?? null;
    },
    getBoundingClientRect() {
      return this.rect;
    },
  };
}

var rows = [
  row({
    "data-yii-debug-tag": "web-zero",
    "data-yii-debug-method": "GET",
    "data-yii-debug-url": "https://example.test/first",
    "data-yii-debug-status": "0",
  }),
  row({
    "data-yii-debug-tag": "console-success",
    "data-yii-debug-method": "CONSOLE",
    "data-yii-debug-url": "php yii migrate/up",
    "data-yii-debug-status": "0",
  }),
  row({
    "data-yii-debug-tag": "console-failure",
    "data-yii-debug-method": "CONSOLE",
    "data-yii-debug-url": "php yii migrate/down",
    "data-yii-debug-status": "1",
  }),
  row({
    "data-yii-debug-tag": "console-high-exit",
    "data-yii-debug-method": "CONSOLE",
    "data-yii-debug-url": "php yii queue/run",
    "data-yii-debug-status": "200",
  }),
  row({
    "data-yii-debug-tag": "lowercase-console",
    "data-yii-debug-method": "console",
    "data-yii-debug-url": "https://example.test/spoofed",
    "data-yii-debug-status": "0",
  }),
];

/* The first row starts inside the viewport so the import itself does not scroll. */
rows[0].rect = { top: 10, bottom: 20, height: 10 };

var statusField = {
  attributes: { "data-snapshot-field": "status" },
  classList: classList(),
  textContent: "",
  getAttribute(name) {
    return this.attributes[name] ?? null;
  },
};

var olderButton = {
  disabled: false,
  getAttribute(name) {
    return name === "data-yii-debug-cursor" ? "older" : null;
  },
};

var section = {
  getAttribute() {
    return null;
  },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    return selector === "[data-snapshot-field]" ? [statusField] : [];
  },
  addEventListener(type, listener) {
    if (type === "click") {
      clickHandler = listener;
    }
  },
  contains() {
    return true;
  },
};

globalThis.document = {
  documentElement: { clientHeight: 600 },
  querySelector(selector) {
    return selector === "[data-yii-debug-history-cursor]" ? section : null;
  },
  querySelectorAll(selector) {
    return selector === "tr[data-yii-debug-tag]" ? rows : [];
  },
};
globalThis.window = {
  innerHeight: 800,
  location: { href: "https://example.test/debug" },
  scrollY: 0,
  matchMedia(query) {
    mediaQueries.push(query);

    return { matches: reducedMotion };
  },
  scrollTo(options) {
    scrolls.push(options);
  },
};

await import("../src/core/history-cursor.js");

function clickOlder() {
  clickHandler({
    preventDefault() {},
    target: {
      closest(selector) {
        return selector === "[data-yii-debug-cursor]" ? olderButton : null;
      },
    },
  });
}

function assertStatus(text, variant) {
  assert.equal(statusField.textContent, text);
  ["2xx", "3xx", "4xx", "5xx", "none"].forEach(function (name) {
    assert.equal(
      statusField.classList.contains("yii-debug-status-" + name),
      name === variant,
      "Only the '" + variant + "' status class may remain.",
    );
  });
}

test("an uncaptured HTTP status keeps the dash placeholder", () => {
  assertStatus("–", "none");
  assert.deepEqual(scrolls, []);
});

test("a console exit code of zero reads as a successful exit", () => {
  clickOlder();

  assertStatus("0", "2xx");
});

test("a non-zero console exit code reads as a failure, even in the HTTP success range", () => {
  clickOlder();

  assertStatus("1", "5xx");

  clickOlder();

  assertStatus("200", "5xx");
});

test("only the exact CONSOLE method selects the exit-code reading", () => {
  clickOlder();

  assertStatus("–", "none");
});

test("scrolling honours the reduced-motion preference", () => {
  assert.equal(scrolls.length, 4);
  assert.deepEqual(
    scrolls.map(function (options) {
      return options.behavior;
    }),
    ["auto", "auto", "auto", "auto"],
  );
  assert.equal(mediaQueries[0], "(prefers-reduced-motion: reduce)");
});

test("scrolling stays smooth when reduced motion is not requested", () => {
  reducedMotion = false;
  rows[3].rect = { top: 900, bottom: 940, height: 40 };

  clickHandler({
    preventDefault() {},
    target: {
      closest(selector) {
        return selector === "[data-yii-debug-cursor]"
          ? {
              disabled: false,
              getAttribute(name) {
                return name === "data-yii-debug-cursor" ? "newer" : null;
              },
            }
          : null;
      },
    },
  });

  assert.equal(scrolls.length, 5);
  assert.equal(scrolls[4].behavior, "smooth");
  assertStatus("200", "5xx");
});
