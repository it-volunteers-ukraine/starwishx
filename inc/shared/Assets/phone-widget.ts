/**
 * intlTelInput, as the stores use it
 *
 * The widget comes from its CDN as a classic script and sets
 * window.intlTelInput. The Launchpad profile has it enqueued by PHP; the
 * contact form loads it with loadPhoneWidget() once the visitor is near.
 *
 * The types cover the part of its API those two call. They follow the
 * version pinned in PhoneInputAssets::VERSION
 * (inc/shared/Build/PhoneInputAssets.php): check them when it changes.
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

/** PhoneInputAssets::urls() */
export interface PhoneWidgetUrls {
  script: string;
  style: string;
}

declare global {
  interface Window {
    intlTelInput?: PhoneWidgetFactory;
  }
}

/** Add the element to <head>; resolves once its file has loaded. */
function loaded(element: HTMLLinkElement | HTMLScriptElement): Promise<void> {
  const { promise, resolve, reject } = Promise.withResolvers<void>();
  element.addEventListener("load", () => resolve());
  element.addEventListener("error", () =>
    reject(new Error("The phone widget didn't load")),
  );
  document.head.append(element);
  return promise;
}

/**
 * The widget's factory, loading its script and stylesheet if the page
 * doesn't have them. Waits for both, so the widget never shows unstyled;
 * rejects when either fails.
 */
export async function loadPhoneWidget(
  urls: PhoneWidgetUrls,
): Promise<PhoneWidgetFactory> {
  if (window.intlTelInput) return window.intlTelInput;

  const style = document.createElement("link");
  style.rel = "stylesheet";
  style.href = urls.style;
  const script = document.createElement("script");
  script.src = urls.script;
  await Promise.all([loaded(style), loaded(script)]);

  if (!window.intlTelInput) throw new Error("The phone widget isn't there");
  return window.intlTelInput;
}
