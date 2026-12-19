/**
 * Popup Store - Callbacks
 *
 * File: inc/shared/Assets/popup/callbacks.ts
 */
import { getElement } from "@wordpress/interactivity";
import { createFocusSync } from "../focus.ts";
import { popupStore } from "../stores.ts";

const followPopup = createFocusSync();

export const popupCallbacks = {
  /** data-wp-watch on the popup: focus follows it in and out. */
  syncFocus(): void {
    // Read first: a watch re-runs for the state it read.
    const { isOpen } = popupStore().state;
    const { ref } = getElement();
    if (ref) followPopup(isOpen, ref);
  },
};
