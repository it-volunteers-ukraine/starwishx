/**
 * Contact Store — Callbacks
 *
 * File: inc/contact/Assets/contact/callbacks.ts
 */
import { getElement } from "@wordpress/interactivity";
import { isRecord } from "../../../shared/Assets/store-utils.ts";
import { contactStore } from "../stores.ts";
import { setPhoneWidget } from "./phone.ts";

/** Guesses the visitor's country for the dial code. */
const GEO_IP_URL = "https://ipapi.co/json/";

export const contactCallbacks = {
  /**
   * Put intlTelInput on the phone input (data-wp-init). On blur the input
   * takes the full international number, and a valid one clears its error.
   */
  initPhone(): void {
    const { ref } = getElement();
    const factory = window.intlTelInput;
    if (!(ref instanceof HTMLInputElement) || !factory) return;

    const { state } = contactStore();
    const widget = factory(ref, {
      initialCountry: "auto",
      geoIpLookup(success: (iso2: string) => void, failure: () => void): void {
        fetch(GEO_IP_URL)
          .then((response) => response.json())
          .then((data: unknown) => {
            const code = isRecord(data) ? data.country_code : undefined;
            if (typeof code === "string" && code) success(code);
            else failure();
          })
          .catch(() => failure());
      },
      countryOrder: ["ua", "pl", "de", "us", "gb"],
      excludeCountries: state.config.excludedPhoneCountries,
      nationalMode: true,
      formatAsYouType: true,
      strictMode: true,
      countrySearch: true,
    });
    setPhoneWidget(widget);

    ref.addEventListener("blur", () => {
      try {
        const full = widget.getNumber();
        if (full) {
          ref.value = full;
          state.fields.phone = full;
        }
      } catch {
        // intlTelInput may throw once destroyed.
      }
      if (widget.isValidNumber()) state.errors.phone = null;
    });
  },
};
