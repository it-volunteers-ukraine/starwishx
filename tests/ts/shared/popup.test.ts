/**
 * The login popup of the listing, opportunity and project pages.
 *
 * File: tests/ts/shared/popup.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { popupActions } from "../../../inc/shared/Assets/popup/actions.ts";
import { fake } from "../support/interactivity.ts";

let state: { isOpen: boolean };

const press = (key: string) =>
  popupActions.closeOnEscape({ key } as KeyboardEvent);

beforeEach(() => {
  state = { isOpen: false };
  fake.stores.set("popup", state);
});

describe("opening and closing", () => {
  it("opens, and closes from the button and the backdrop", () => {
    popupActions.open();
    expect(state.isOpen).toBe(true);
    popupActions.close();
    expect(state.isOpen).toBe(false);
  });

  it("closes on Escape only", () => {
    state.isOpen = true;
    press("Enter");
    expect(state.isOpen).toBe(true);
    press("Escape");
    expect(state.isOpen).toBe(false);
  });

  it("stays closed on Escape", () => {
    press("Escape");
    expect(state.isOpen).toBe(false);
  });
});

describe("trapFocus", () => {
  // An empty dialog: enough to see whether the trap looks into it.
  const querySelectorAll = vi.fn<() => HTMLElement[]>(() => []);

  beforeEach(() => {
    querySelectorAll.mockClear();
    fake.ref = { querySelectorAll } as unknown as HTMLElement;
  });

  it("handles Tab while the popup is open", () => {
    state.isOpen = true;
    popupActions.trapFocus({ key: "Tab" });
    expect(querySelectorAll).toHaveBeenCalledOnce();
  });

  it("ignores Tab while it is closed, and other keys", () => {
    popupActions.trapFocus({ key: "Tab" });
    state.isOpen = true;
    popupActions.trapFocus({ key: "a" });
    expect(querySelectorAll).not.toHaveBeenCalled();
  });
});
