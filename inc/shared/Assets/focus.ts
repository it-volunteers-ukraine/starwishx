/**
 * Keyboard focus in popups and drawers.
 * Used by the listing, menu and popup stores.
 *
 * File: inc/shared/Assets/focus.ts
 */

/** Controls Tab can land on. */
const FOCUSABLE = [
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
 * got there would be invisible. Call it for a Tab keydown, from a
 * withSyncEvent action - it preventDefault()s the keystroke it redirects.
 */
export function keepTabInside(event: KeyboardEvent, container: Element): void {
  const focusable = [
    ...container.querySelectorAll<HTMLElement>(FOCUSABLE),
  ].filter((el) => el.checkVisibility());
  const first = focusable[0];
  const last = focusable.at(-1);
  if (!first || !last) return;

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
 */
export function createFocusSync(): (isOpen: boolean, popup: Element) => void {
  /** What had focus when the popup opened. */
  let opener: Element | null = null;
  /** The open state last acted on. */
  let wasOpen = false;

  return (isOpen, popup) => {
    if (isOpen === wasOpen) return;
    wasOpen = isOpen;

    if (isOpen) {
      opener = document.activeElement;
      popup.querySelector<HTMLElement>(".popup__close")?.focus();
      return;
    }

    const current = document.activeElement;
    const lost = !current || current === document.body;
    if (
      opener instanceof HTMLElement &&
      opener.isConnected &&
      (lost || popup.contains(current))
    ) {
      opener.focus();
    }
    opener = null;
  };
}
