/**
 * intlTelInput, as the stores use it
 *
 * The widget is loaded from its CDN as a classic script (ContactCore,
 * ProfilePanel) and sets window.intlTelInput; these types cover the part of
 * its API the contact form and the Launchpad profile call.
 *
 * File: inc/shared/Assets/phone-widget.ts
 */

/** An intlTelInput instance on one <input type="tel">. */
export interface PhoneWidget {
  setNumber(number: string): void;
  getNumber(): string;
  isValidNumber(): boolean | null;
  getSelectedCountryData(): { iso2?: string };
}

/** The intlTelInput factory. */
export type PhoneWidgetFactory = (
  input: HTMLInputElement,
  options: Record<string, unknown>,
) => PhoneWidget;

declare global {
  interface Window {
    intlTelInput?: PhoneWidgetFactory;
  }
}
