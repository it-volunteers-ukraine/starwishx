/**
 * Contact Store — Actions
 *
 * Feedback:
 *   - field errors  → the span under each field (state.errors.{name})
 *   - server errors → the alert above Send, hidden after 5 s (state.serverError)
 *   - success       → the popup, hidden after 3 s (state.showSuccess)
 *   - loading       → Send's text swaps (state.isSubmitting)
 *
 * File: inc/contact/Assets/contact/actions.ts
 */
import { getElement, withSyncEvent } from "@wordpress/interactivity";
import {
  ApiError,
  isKeyOf,
  isRecord,
  nonceFetch,
} from "../../../shared/Assets/store-utils.ts";
import { contactStore } from "../stores.ts";
import { type ContactField, FIELDS, type SendResponse } from "../types.ts";
import { phoneWidget } from "./phone.ts";

const EMAIL_RE = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;

/** How long each message shows, in ms. */
const SHOW_FOR = { success: 3000, error: 5000 } as const;

type Message = keyof typeof SHOW_FOR;
type FieldElement = HTMLInputElement | HTMLTextAreaElement;

const isSendResponse = (data: unknown): data is SendResponse =>
  isRecord(data) && typeof data.message === "string";

const isFieldElement = (element: unknown): element is FieldElement =>
  element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement;

const emptyFields = (): Record<ContactField, string> => ({
  name: "",
  phone: "",
  email: "",
  message: "",
});

const noErrors = (): Record<ContactField, string | null> => ({
  name: null,
  phone: null,
  email: null,
  message: null,
});

/** The form's control named `name`. */
function control(form: HTMLFormElement, name: string): FieldElement | null {
  const element = form.querySelector(`[name="${name}"]`);
  return isFieldElement(element) ? element : null;
}

// --- Hiding messages ----------------------------------------------------

const timers: Partial<Record<Message, ReturnType<typeof setTimeout>>> = {};

/** Run `hide` once the message has shown long enough, replacing a pending one. */
function hideLater(which: Message, hide: () => void): void {
  cancelHide(which);
  timers[which] = setTimeout(() => {
    delete timers[which];
    hide();
  }, SHOW_FOR[which]);
}

function cancelHide(which: Message): void {
  clearTimeout(timers[which]);
  delete timers[which];
}

/** Drop every pending hide (tests start each case clean). */
export function cancelPendingHides(): void {
  cancelHide("success");
  cancelHide("error");
}

// --- Actions ------------------------------------------------------------

export const contactActions = {
  /** Every field's input event: keep its value, clear its error once filled. */
  updateField(): void {
    const { ref } = getElement();
    if (!isFieldElement(ref)) return;
    const { name, value } = ref;
    if (!isKeyOf(FIELDS, name)) return;

    const { state } = contactStore();
    state.fields[name] = value;
    if (value.trim()) state.errors[name] = null;
  },

  /**
   * Check the form, then POST it. withSyncEvent: it cancels the native
   * submit. An invalid form focuses its first invalid field. Send is only
   * aria-disabled while a message is on its way (it keeps focus), so a
   * second submit meanwhile is ignored here.
   */
  submit: withSyncEvent(async (event: Event): Promise<void> => {
    event.preventDefault();

    const { ref: form } = getElement();
    if (!(form instanceof HTMLFormElement)) return;

    const { state } = contactStore();
    if (state.isSubmitting) return;
    const { config } = state;
    const { messages } = config;

    state.serverError = null;
    cancelHide("error");

    const errors = noErrors();
    const invalid: (FieldElement | null)[] = [];
    const markInvalid = (
      field: ContactField,
      message: string,
      element: FieldElement | null,
    ): void => {
      errors[field] = message;
      invalid.push(element);
    };

    for (const input of form.querySelectorAll("[required]")) {
      if (
        isFieldElement(input) &&
        isKeyOf(FIELDS, input.name) &&
        !input.value.trim()
      ) {
        markInvalid(input.name, messages.required, input);
      }
    }

    const email = state.fields.email.trim();
    if (email && !errors.email && !EMAIL_RE.test(email)) {
      markInvalid("email", messages.invalidEmail, control(form, "email"));
    }

    const widget = phoneWidget();
    if (widget && state.fields.phone.trim() && !widget.isValidNumber()) {
      markInvalid("phone", messages.invalidPhone, control(form, "phone"));
    }

    state.errors = errors;
    if (invalid.length > 0) {
      invalid.find((element) => element !== null)?.focus();
      return;
    }

    // The full international number, not the national one typed.
    if (widget?.isValidNumber()) state.fields.phone = widget.getNumber();

    state.isSubmitting = true;
    state.showSuccess = false;
    cancelHide("success");

    try {
      await nonceFetch(config, `${config.restUrl}send`, isSendResponse, {
        method: "POST",
        body: {
          ...state.fields,
          honeypot: control(form, "honeypot")?.value ?? "",
        },
      });

      state.showSuccess = true;
      state.fields = emptyFields();
      state.errors = noErrors();
      form.reset();
      widget?.setNumber("");
      hideLater("success", () => {
        state.showSuccess = false;
      });
    } catch (error) {
      // The server's own (translated) message; anything else - a network
      // error, HTML from a crash - gets the generic one.
      state.serverError =
        (error instanceof ApiError && error.serverMessage) ||
        messages.errorText;
      hideLater("error", () => {
        state.serverError = null;
      });
    } finally {
      state.isSubmitting = false;
    }
  }),

  /** A click on the success popup closes it. */
  dismissPopup(): void {
    contactStore().state.showSuccess = false;
    cancelHide("success");
  },
};
