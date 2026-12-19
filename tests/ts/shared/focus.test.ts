/**
 * Keyboard focus in popups and drawers: Tab stays inside, and focus follows
 * a popup in and out.
 *
 * File: tests/ts/shared/focus.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import {
  createFocusSync,
  keepTabInside,
} from "../../../inc/shared/Assets/focus.ts";

const page: { activeElement: unknown; body: object } = {
  activeElement: null,
  body: {},
};

/** A control that takes focus; `visible` is what checkVisibility() says. */
function control(visible = true): HTMLElement {
  // tests/ts/support/dom.ts: the stand-in HTMLElement can be constructed.
  const element = new HTMLElement();
  return Object.assign(element, {
    isConnected: true,
    checkVisibility: () => visible,
    focus: () => {
      page.activeElement = element;
    },
  });
}

/** A popup or drawer holding `controls`; the first is its close button. */
const box = (...controls: HTMLElement[]) =>
  ({
    querySelectorAll: () => controls,
    querySelector: () => controls[0] ?? null,
    contains: (node: HTMLElement) => controls.includes(node),
  }) as unknown as Element;

beforeEach(() => {
  page.activeElement = page.body;
  vi.stubGlobal("document", page);
});

describe("keepTabInside", () => {
  const [first, middle, last] = [control(), control(), control()];
  const container = box(control(false), first, middle, last, control(false));

  /** Was the keystroke redirected? */
  const tab = (shiftKey = false, inside = container) => {
    const preventDefault = vi.fn<() => void>();
    keepTabInside(
      { shiftKey, preventDefault } as unknown as KeyboardEvent,
      inside,
    );
    return preventDefault.mock.calls.length === 1;
  };

  it("wraps from the last visible control to the first", () => {
    last.focus();
    expect(tab()).toBe(true);
    expect(page.activeElement).toBe(first);
  });

  it("wraps from the first visible control to the last", () => {
    first.focus();
    expect(tab(true)).toBe(true);
    expect(page.activeElement).toBe(last);
  });

  it("leaves Tab between the controls to the browser", () => {
    middle.focus();
    expect([tab(), tab(true)]).toEqual([false, false]);
    expect(page.activeElement).toBe(middle);
  });

  it("brings focus back from outside", () => {
    expect(tab()).toBe(true);
    expect(page.activeElement).toBe(first);
    page.activeElement = page.body;
    expect(tab(true)).toBe(true);
    expect(page.activeElement).toBe(last);
  });

  it("does nothing without a visible control", () => {
    expect(tab(false, box(control(false)))).toBe(false);
    expect(page.activeElement).toBe(page.body);
  });
});

describe("createFocusSync", () => {
  const opener = control();
  const close = control();
  const link = control();
  const popup = box(close, link);
  let follow: ReturnType<typeof createFocusSync>;

  beforeEach(() => {
    follow = createFocusSync();
    opener.focus();
  });

  it("leaves focus alone at hydration", () => {
    follow(false, popup);
    expect(page.activeElement).toBe(opener);
  });

  it("moves to the close button, and back to the opener", () => {
    follow(true, popup);
    expect(page.activeElement).toBe(close);
    link.focus();
    follow(false, popup);
    expect(page.activeElement).toBe(opener);
  });

  it("goes back when focus was lost with the popup", () => {
    follow(true, popup);
    page.activeElement = page.body;
    follow(false, popup);
    expect(page.activeElement).toBe(opener);
  });

  it("stays where the visitor has already moved it", () => {
    const elsewhere = control();
    follow(true, popup);
    elsewhere.focus();
    follow(false, popup);
    expect(page.activeElement).toBe(elsewhere);
  });

  it("doesn't go back to an opener that has left the page", () => {
    const gone = control();
    gone.focus();
    follow(true, popup);
    Object.assign(gone, { isConnected: false });
    follow(false, popup);
    expect(page.activeElement).toBe(close);
  });
});
