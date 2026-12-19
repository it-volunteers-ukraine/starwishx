/**
 * The header's login popup: a guest's click on a gated link is cancelled
 * and opens it, and the close button and Escape close it.
 *
 * File: tests/ts/menu/actions.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { menuActions } from "../../../inc/menu/Assets/menu/actions.ts";
import type { MenuState } from "../../../inc/menu/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

let state: MenuState;

const press = (key: string) =>
  menuActions.closeOnEscape({ key } as KeyboardEvent);

beforeEach(() => {
  state = { showAuthPopup: false };
  fake.stores.set("menu", state);
});

describe("handleAuthGate", () => {
  it("cancels the click and opens the popup", () => {
    const preventDefault = vi.fn<() => void>();
    menuActions.handleAuthGate({ preventDefault });
    expect(preventDefault).toHaveBeenCalledOnce();
    expect(state.showAuthPopup).toBe(true);
  });
});

describe("closing", () => {
  it("closes from the button and the backdrop", () => {
    state.showAuthPopup = true;
    menuActions.closeAuthPopup();
    expect(state.showAuthPopup).toBe(false);
  });

  it("closes on Escape", () => {
    state.showAuthPopup = true;
    press("Escape");
    expect(state.showAuthPopup).toBe(false);
  });

  it("stays open on other keys", () => {
    state.showAuthPopup = true;
    press("Enter");
    expect(state.showAuthPopup).toBe(true);
  });

  it("leaves a closed popup closed on Escape", () => {
    press("Escape");
    expect(state.showAuthPopup).toBe(false);
  });
});
