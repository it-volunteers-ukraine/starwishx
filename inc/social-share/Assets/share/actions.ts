/**
 * Social Share Store - Actions
 *
 * File: inc/social-share/Assets/share/actions.ts
 */
import { getContext, getElement } from "@wordpress/interactivity";
import { type ShareContext, socialShareStore } from "../stores.ts";
import { copyText } from "./clipboard.ts";

/** How long the status text stays. */
const STATUS_MS = 2500;

function clearStatus(ctx: ShareContext): void {
  clearTimeout(ctx._timeoutId);
  ctx.statusText = "";
}

function closePanel(ctx: ShareContext): void {
  ctx.isOpen = false;
  clearStatus(ctx);
}

export const shareActions = {
  toggle(): void {
    const ctx = getContext<ShareContext>();
    if (ctx.isOpen) closePanel(ctx);
    else ctx.isOpen = true;
  },

  /** Copies the page's link and says for a moment how it went. */
  async copyLink(): Promise<void> {
    // Read before the await: the element's scope is gone after it.
    const ctx = getContext<ShareContext>();
    const { i18n } = socialShareStore().state;

    let label: string;
    try {
      await copyText(ctx.shareUrl);
      label = i18n.copiedLabel;
    } catch {
      label = i18n.copyFailed;
    }

    clearStatus(ctx);
    ctx.statusText = label;
    ctx._timeoutId = setTimeout(() => clearStatus(ctx), STATUS_MS);
  },

  closeOnLink(): void {
    closePanel(getContext<ShareContext>());
  },

  /** Escape closes the open panel, wherever focus is, and returns it to the button. */
  handleKeydown(event: KeyboardEvent): void {
    const ctx = getContext<ShareContext>();
    if (event.key !== "Escape" || !ctx.isOpen) return;

    closePanel(ctx);
    getElement()
      .ref?.querySelector<HTMLElement>("[data-social-share-trigger]")
      ?.focus();
  },

  /** A click, or the focus, outside the open popover closes it. */
  closeFromOutside(event: MouseEvent | FocusEvent): void {
    const ctx = getContext<ShareContext>();
    if (!ctx.isOpen) return;

    const { ref } = getElement();
    // The target of a click or a focus is always a node.
    if (ref && !ref.contains(event.target as Node)) closePanel(ctx);
  },
};
