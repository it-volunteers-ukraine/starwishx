/**
 * Popup Store - Actions
 *
 * File: inc/shared/Assets/popup/actions.ts
 */
import { getElement, withSyncEvent } from "@wordpress/interactivity";
import { keepTabInside } from "../focus.ts";
import type { SyncAwareAction } from "../store-utils.ts";
import { popupStore } from "../stores.ts";

// The explicit type breaks the circle PopupStore -> popupActions -> popupStore().
const trapFocus: SyncAwareAction = withSyncEvent(
  (event: KeyboardEvent): void => {
    if (event.key !== "Tab" || !popupStore().state.isOpen) return;
    const { ref } = getElement();
    if (ref) keepTabInside(event, ref);
  },
);

export const popupActions = {
  open(): void {
    popupStore().state.isOpen = true;
  },

  close(): void {
    popupStore().state.isOpen = false;
  },

  /**
   * Escape closes the open popup, wherever focus is. Bound with
   * data-wp-on-document--keydown on the popup.
   */
  closeOnEscape(event: KeyboardEvent): void {
    const { state } = popupStore();
    if (event.key === "Escape" && state.isOpen) state.isOpen = false;
  },

  /**
   * Keeps Tab inside the dialog (aria-modal). Bound with
   * data-wp-on--keydown on the dialog; withSyncEvent because
   * keepTabInside() preventDefault()s the keystroke it redirects.
   */
  trapFocus,
};
