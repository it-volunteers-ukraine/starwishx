/**
 * Desktop submenus (Menu\Walkers\DesktopWalker).
 *
 * The styles open a submenu on hover and on keyboard focus
 * (src/scss/components/header/_menu.scss). This adds what CSS cannot: Escape
 * closes it without moving the pointer or the focus (WCAG 1.4.13). It opens
 * again once both have left.
 */

const DISMISSED = "is-dismissed";

document.addEventListener("DOMContentLoaded", () => {
  const parents = document.querySelectorAll(
    ".header .menu > .menu-item-has-children",
  );

  for (const parent of parents) {
    document.addEventListener("keydown", (event) => {
      if (event.key !== "Escape") return;
      if (!parent.matches(":hover, :focus-within")) return;
      // First: focus can't stay on a tile that is about to go.
      if (parent.querySelector(".sub-menu :focus")) {
        parent.querySelector("a")?.focus();
      }
      parent.classList.add(DISMISSED);
    });

    parent.addEventListener("pointerleave", () => {
      if (!parent.matches(":focus-within")) parent.classList.remove(DISMISSED);
    });

    parent.addEventListener("focusout", (event) => {
      const next = event instanceof FocusEvent ? event.relatedTarget : null;
      if (next instanceof Node && parent.contains(next)) return;
      if (!parent.matches(":hover")) parent.classList.remove(DISMISSED);
    });
  }
});
