/**
 * Popup Store - Interactivity API
 *
 * The login popup (template-parts/element-popup.php) on the listing, single
 * opportunity and single project pages, whose stores import this file. Any
 * store opens it with popupStore().actions.open() (stores.ts).
 *
 * Keyboard: Escape closes it, Tab stays inside it while it is open, and
 * focus moves into it on open and back to where it was on close.
 *
 * The logic is in popup/ (tests/ts imports that, not this file).
 *
 * File: inc/shared/Assets/popup-store.ts
 */
import { store } from "@wordpress/interactivity";
import { popupActions } from "./popup/actions.ts";
import { popupCallbacks } from "./popup/callbacks.ts";
import type { PopupStore } from "./stores.ts";

store<PopupStore>("popup", {
  // Client-only: PHP doesn't hydrate it.
  state: { isOpen: false },
  actions: popupActions,
  callbacks: popupCallbacks,
});
