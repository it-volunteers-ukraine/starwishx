/**
 * Shared utilities for Interactivity API stores.
 * Imported by the listing, menu and popup stores.
 *
 * File: inc/shared/Assets/shared-utils.js
 */

/**
 * Controls Tab can land on (keepTabInside).
 */
export const FOCUSABLE = [
  "a[href]",
  "button:not([disabled])",
  "input:not([disabled])",
  "select:not([disabled])",
  "textarea:not([disabled])",
  "summary",
  '[tabindex]:not([tabindex="-1"])',
].join(",");

/**
 * Keeps Tab inside an open drawer or modal: past its last visible control
 * Tab wraps to the first, Shift+Tab the other way round, and focus that is
 * outside comes back in. The page behind sits under a backdrop, so focus that
 * got there would be invisible. Call it from a withSyncEvent action - it
 * preventDefault()s the keystroke it redirects.
 *
 * @param {KeyboardEvent} event - A Tab keydown.
 * @param {Element} container - The drawer or dialog.
 */
export function keepTabInside(event, container) {
  const candidates = [...container.querySelectorAll(FOCUSABLE)];
  const focusable = candidates.filter((el) => el.checkVisibility());
  if (focusable.length === 0) return;

  const first = focusable[0];
  const last = focusable[focusable.length - 1];
  const current = document.activeElement;
  const outside = !container.contains(current);

  if (event.shiftKey && (outside || current === first)) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && (outside || current === last)) {
    event.preventDefault();
    first.focus();
  }
}

/**
 * Makes focus follow a popup: to its close button when it opens, and back to
 * what had focus before when it closes, unless focus has already moved
 * elsewhere. One per popup store, as it remembers the opener.
 *
 * Call the returned function from a data-wp-watch on the popup. Watch re-runs
 * come after the next frame, so the open popup is visible, and therefore
 * focusable, by then. The first run, at hydration, sees no change and leaves
 * focus alone.
 *
 * @returns {(isOpen: boolean, popup: Element) => void}
 */
export function createFocusSync() {
  /** What had focus when the popup opened. */
  let opener = null;
  /** The open state last acted on. */
  let wasOpen = false;

  return (isOpen, popup) => {
    if (isOpen === wasOpen) return;
    wasOpen = isOpen;

    if (isOpen) {
      opener = document.activeElement;
      popup.querySelector(".popup__close")?.focus();
      return;
    }

    const current = document.activeElement;
    const lost = !current || current === document.body;
    if (opener?.isConnected && (lost || popup.contains(current))) {
      opener.focus();
    }
    opener = null;
  };
}
