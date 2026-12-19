/**
 * Mobile menu (header.php): the burger button opens it, the cross closes it.
 *
 * body.menu-open is the one switch: the styles show the menu, fade it and
 * lock the page behind it (src/scss/components/header/_mobile.scss). This
 * sets it, tells screen readers, and moves focus, as the two buttons replace
 * each other. A click outside and Escape close the menu too.
 *
 * Clicks and keys meant for a dialog opened from the menu (the site search,
 * the login popup) belong to that dialog, so they leave the menu alone.
 *
 * Pages without the site header (/gateway/) have no buttons; nothing runs.
 */

/** The element an event happened on, or null (the document, a window). */
const elementOf = (event: Event) =>
  event.target instanceof Element ? event.target : null;

/** The site search (<dialog>) and the login popup (.popup, header.php). */
const DIALOGS = "dialog, .popup";

document.addEventListener("DOMContentLoaded", () => {
  const openButton = document.querySelector(".burger-menu-button");
  const closeButton = document.querySelector(".close-menu-button");
  if (!(openButton instanceof HTMLButtonElement)) return;
  if (!(closeButton instanceof HTMLButtonElement)) return;

  const isOpen = () => document.body.classList.contains("menu-open");

  /** Without scrolling: the page stays where the visitor left it. */
  const focus = (button: HTMLButtonElement) =>
    button.focus({ preventScroll: true });

  const setOpen = (open: boolean) => {
    document.body.classList.toggle("menu-open", open);
    openButton.setAttribute("aria-expanded", String(open));
  };

  openButton.addEventListener("click", () => {
    setOpen(true);
    focus(closeButton);
  });

  closeButton.addEventListener("click", () => {
    setOpen(false);
    focus(openButton);
  });

  document.addEventListener("click", (event) => {
    const target = elementOf(event);
    if (!isOpen() || target?.closest(DIALOGS)) return;
    const inside = target?.closest(
      ".burger-menu, .burger-menu-button, .mobile-header-buttons",
    );
    if (!inside) setOpen(false);
  });

  // An open popup takes Escape even when focus is not in it (after a click on
  // its text). Capture: this has to look before the popup's own listener, also
  // on the document, hides it.
  document.addEventListener(
    "keydown",
    (event) => {
      if (event.key !== "Escape" || !isOpen()) return;
      if (elementOf(event)?.closest(DIALOGS)) return;
      if (document.querySelector(".popup:not([hidden])")) return;
      setOpen(false);
      focus(openButton);
    },
    { capture: true },
  );
});
