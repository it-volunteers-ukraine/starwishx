/**
 * Popup Store — Interactivity API
 *
 * Minimal store for a reusable popup/modal.
 * Any other store can open it via: store("popup").actions.open()
 *
 * Keyboard (bound in template-parts/element-popup.php): Escape closes it,
 * Tab stays inside it while it is open, and focus moves into it on open and
 * back to where it was on close.
 *
 * File: inc/shared/Assets/popup-store.js
 */

import { store, getElement, withSyncEvent } from "@wordpress/interactivity";
import { createFocusSync, keepTabInside } from "./shared-utils.js";

const followPopup = createFocusSync();

store("popup", {
  state: { isOpen: false },
  actions: {
    open() {
      store("popup").state.isOpen = true;
    },
    close() {
      store("popup").state.isOpen = false;
    },

    /**
     * Escape closes the open popup, wherever focus is. Bound with
     * data-wp-on-document--keydown on the popup.
     */
    closeOnEscape(event) {
      const { state } = store("popup");
      if (event.key === "Escape" && state.isOpen) state.isOpen = false;
    },

    /**
     * Keeps Tab inside the dialog (aria-modal). Bound with
     * data-wp-on--keydown on the dialog; withSyncEvent because
     * keepTabInside() preventDefault()s the keystroke it redirects.
     */
    trapFocus: withSyncEvent((event) => {
      if (event.key !== "Tab" || !store("popup").state.isOpen) return;
      keepTabInside(event, getElement().ref);
    }),
  },
  callbacks: {
    /** data-wp-watch on the popup: focus follows it in and out. */
    syncFocus() {
      followPopup(store("popup").state.isOpen, getElement().ref);
    },
  },
});
