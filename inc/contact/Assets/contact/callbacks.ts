/**
 * Contact Store — Callbacks
 *
 * File: inc/contact/Assets/contact/callbacks.ts
 */
import { getElement } from "@wordpress/interactivity";
import {
  loadPhoneWidget,
  type PhoneWidgetFactory,
} from "../../../shared/Assets/phone-widget.ts";
import { contactStore } from "../stores.ts";
import type { ContactState } from "../types.ts";
import { setPhoneWidget } from "./phone.ts";

/** How far ahead of the phone input its widget starts loading. */
const LOAD_AHEAD = "600px 0px";

/**
 * Put intlTelInput on the input. On blur the input takes the full
 * international number, and a valid one clears its error.
 */
function attachWidget(
  input: HTMLInputElement,
  factory: PhoneWidgetFactory,
  state: ContactState,
): void {
  const widget = factory(input, {
    initialCountry: "ua",
    countryOrder: ["ua", "pl", "de", "us", "gb"],
    excludeCountries: state.config.excludedPhoneCountries,
    nationalMode: true,
    formatAsYouType: true,
    strictMode: true,
    countrySearch: true,
  });
  setPhoneWidget(widget);

  const useFullNumber = (): void => {
    try {
      const full = widget.getNumber();
      if (full) {
        input.value = full;
        state.fields.phone = full;
      }
    } catch {
      // intlTelInput may throw once destroyed.
    }
    if (widget.isValidNumber()) state.errors.phone = null;
  };
  input.addEventListener("blur", useFullNumber);
  // Typed before the widget was there.
  if (input.value) useFullNumber();
}

export const contactCallbacks = {
  /**
   * Load the phone widget once its input is near (data-wp-init). Until then,
   * or if the CDN fails, the input is a plain one and the server checks the
   * number.
   */
  initPhone(): (() => void) | undefined {
    const { ref } = getElement();
    if (!(ref instanceof HTMLInputElement)) return undefined;

    const { state } = contactStore();
    const stop = new AbortController();

    const load = async (): Promise<void> => {
      let factory: PhoneWidgetFactory;
      try {
        factory = await loadPhoneWidget(state.config.phoneWidget);
      } catch {
        return;
      }
      if (stop.signal.aborted) return;

      const attach = (): void => attachWidget(ref, factory, state);
      // The widget moves the input into a wrapper, which would drop the focus.
      if (document.activeElement === ref) {
        ref.addEventListener("blur", attach, {
          once: true,
          signal: stop.signal,
        });
      } else {
        attach();
      }
    };

    const observer = new IntersectionObserver(
      (entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return;
        observer.disconnect();
        void load();
      },
      { rootMargin: LOAD_AHEAD },
    );
    observer.observe(ref);

    return () => {
      observer.disconnect();
      stop.abort();
    };
  },
};
