/**
 * Social Share Store - Copying to the clipboard
 *
 * File: inc/social-share/Assets/share/clipboard.ts
 */

/**
 * Copies from the page, for where the Clipboard API is missing (pages
 * without HTTPS) or refused. Selects plain text, not a field: a field would
 * take the focus, and the popover closes when the focus leaves it.
 */
function copyFromPage(text: string): void {
  const holder = document.createElement("span");
  holder.textContent = text;
  holder.style.position = "fixed";
  holder.style.insetBlockStart = "0";
  holder.style.opacity = "0";
  holder.style.userSelect = "text";
  document.body.append(holder);

  const selection = getSelection();
  selection?.selectAllChildren(holder);
  // Deprecated, but the only way to copy where navigator.clipboard is
  // undefined (no HTTPS); nothing replaces it there.
  // oxlint-disable-next-line typescript/no-deprecated
  const copied = document.execCommand("copy");
  selection?.removeAllRanges();
  holder.remove();

  if (!copied) throw new Error("Fallback clipboard copy failed.");
}

/** Rejects when the text could not be copied. */
export async function copyText(text: string): Promise<void> {
  // navigator.clipboard is undefined on pages without HTTPS.
  if (window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(text);
      return;
    } catch {
      // Refused: copy from the page.
    }
  }
  copyFromPage(text);
}
