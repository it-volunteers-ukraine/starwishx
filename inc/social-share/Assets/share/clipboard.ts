/**
 * Social Share Store - Copying to the clipboard
 *
 * File: inc/social-share/Assets/share/clipboard.ts
 */

/**
 * Copies from a hidden field, for where the Clipboard API is missing (pages
 * without HTTPS) or refused. Selecting the field takes the focus, so it is
 * given back.
 */
function copyFromField(text: string): void {
  const focused = document.activeElement;
  const field = document.createElement("textarea");
  field.value = text;
  field.readOnly = true;
  field.style.position = "absolute";
  field.style.left = "-9999px";
  document.body.append(field);
  field.select();
  const copied = document.execCommand("copy");
  field.remove();
  if (focused instanceof HTMLElement) focused.focus({ preventScroll: true });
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
      // Refused: try the field.
    }
  }
  copyFromField(text);
}
