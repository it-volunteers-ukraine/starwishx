/**
 * Chat Store - Where focus goes when its button disappears
 *
 * "Mark as read", "Mark all read" and the last "Load more" hide once they are
 * done, and the browser would drop focus to the page's start. Each of these
 * moves it only if the button has it, so nobody is pulled away from elsewhere.
 * Markup: ChatPanel::render().
 *
 * File: inc/chat/Assets/chat/focus.ts
 */

const ITEM_LINK = ".activity-item__text a";

function focus(element: Element | null | undefined): void {
  if (element instanceof HTMLElement) element.focus();
}

const panelOf = (button: Element) => button.closest(".launchpad-panel");

/** From a notification's "Mark as read" to its title's link. */
export function focusItemLink(row: HTMLElement | null): void {
  const button = row?.querySelector(".activity-item__read");
  if (button && button === document.activeElement) {
    focus(row?.querySelector(ITEM_LINK));
  }
}

/** From "Mark all read" to the panel's heading. */
export function focusHeading(button: HTMLElement | null): void {
  if (button && button === document.activeElement) {
    focus(panelOf(button)?.querySelector(".panel-title"));
  }
}

/**
 * From "Load more" to the first notification it added, at `index` in the feed.
 * The double rAF waits for the Interactivity API to draw it.
 */
export function focusAddedItem(
  button: HTMLElement | null,
  index: number,
): void {
  if (!button || button !== document.activeElement) return;
  const panel = panelOf(button);
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      focus(
        panel?.querySelectorAll(ITEM_LINK)[index] ??
          panel?.querySelector(".panel-title"),
      );
    });
  });
}
