/**
 * Menu Store - Actions
 *
 * File: inc/menu/Assets/menu/actions.ts
 */
import { getElement, withSyncEvent } from "@wordpress/interactivity";
import { keepTabInside } from "../../../shared/Assets/shared-utils.js";
import type { SyncAwareAction } from "../../../shared/Assets/store-utils.ts";
import { menuStore } from "../stores.ts";

// The explicit types break the circle MenuStore -> menuActions -> menuStore().
const handleAuthGate: SyncAwareAction = withSyncEvent((event: Event): void => {
  event.preventDefault();
  menuStore().state.showAuthPopup = true;
});

const trapFocus: SyncAwareAction = withSyncEvent(
  (event: KeyboardEvent): void => {
    if (event.key !== "Tab" || !menuStore().state.showAuthPopup) return;
    const { ref } = getElement();
    if (ref) keepTabInside(event, ref);
  },
);

export const menuActions = {
  /**
   * A click on a link that needs an account: the popup instead of the page.
   * PHP binds it for guests only (the menu walkers, inc/blocks/hero).
   * withSyncEvent because it cancels the click.
   */
  handleAuthGate,

  closeAuthPopup(): void {
    menuStore().state.showAuthPopup = false;
  },

  /**
   * Escape closes the open popup, wherever focus is. Bound with
   * data-wp-on-document--keydown on the popup.
   */
  closeOnEscape(event: KeyboardEvent): void {
    const { state } = menuStore();
    if (event.key === "Escape" && state.showAuthPopup) {
      state.showAuthPopup = false;
    }
  },

  /**
   * Keeps Tab inside the dialog (aria-modal). Bound with
   * data-wp-on--keydown on the dialog; withSyncEvent because
   * keepTabInside() preventDefault()s the keystroke it redirects.
   */
  trapFocus,
};
