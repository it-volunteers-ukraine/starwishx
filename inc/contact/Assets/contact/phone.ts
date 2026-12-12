/**
 * Contact Store — the phone widget
 *
 * The intlTelInput instance initPhone() puts on the phone input, read by
 * submit(). One contact form per page (ContactCore loads its assets once).
 *
 * File: inc/contact/Assets/contact/phone.ts
 */
import type { PhoneWidget } from "../../../shared/Assets/phone-widget.ts";

let widget: PhoneWidget | null = null;

/** The phone input's widget, or null before initPhone() (or without the CDN script). */
export const phoneWidget = (): PhoneWidget | null => widget;

export function setPhoneWidget(next: PhoneWidget | null): void {
  widget = next;
}
