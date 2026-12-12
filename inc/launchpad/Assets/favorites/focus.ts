/**
 * Favorites Panel — where focus goes when Remove hides its card
 *
 * The focused Remove button disappears with its card, and the browser
 * would drop focus to the page's start. So it moves first: to the next
 * visible card's Remove, else the previous one's (the end of the list),
 * else the panel heading (the last card). Markup: FavoritesPanel::render().
 *
 * File: inc/launchpad/Assets/favorites/focus.ts
 */

const REMOVE = ".favorite-card__remove";

/** The Remove button of the nearest visible card in `direction`. */
function neighbourRemove(
  card: Element,
  direction: "next" | "previous",
): HTMLElement | null {
  const step = (el: Element): Element | null =>
    direction === "next" ? el.nextElementSibling : el.previousElementSibling;

  for (let el = step(card); el; el = step(el)) {
    // <template> (data-wp-each) has no button, and hidden cards are removed ones.
    if (el instanceof HTMLElement && !el.hidden) {
      const button = el.querySelector<HTMLElement>(REMOVE);
      if (button) return button;
    }
  }
  return null;
}

/** Move focus off the card whose Remove button is `button`. */
export function moveFocusFromCard(button: HTMLElement): void {
  const card = button.closest("li");
  const target =
    (card &&
      (neighbourRemove(card, "next") ?? neighbourRemove(card, "previous"))) ??
    button
      .closest(".launchpad-panel")
      ?.querySelector<HTMLElement>(".panel-title");
  target?.focus();
}
