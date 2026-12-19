/**
 * Menu Store - Callbacks
 *
 * File: inc/menu/Assets/menu/callbacks.ts
 */
import { getElement } from "@wordpress/interactivity";
import { createFocusSync } from "../../../shared/Assets/shared-utils.js";
import { menuStore } from "../stores.ts";

const followPopup = createFocusSync();

export const menuCallbacks = {
  /** data-wp-watch on the popup: focus follows it in and out. */
  syncFocus(): void {
    // Read first: a watch re-runs for the state it read.
    const isOpen = menuStore().state.showAuthPopup;
    const { ref } = getElement();
    if (ref) followPopup(isOpen, ref);
  },
};
