/**
 * Contact Store — Types
 *
 * The contact form's contract with ContactCore::hydrateState() and
 * ContactController::send(): change them together.
 *
 * File: inc/contact/Assets/types.ts
 */
import type { PhoneWidgetUrls } from "../../shared/Assets/phone-widget.ts";
import type { contactActions } from "./contact/actions.ts";
import type { contactCallbacks } from "./contact/callbacks.ts";

/** The form's fields, by their input `name` (template-parts/contact-section.php). */
export const FIELDS = ["name", "phone", "email", "message"] as const;

export type ContactField = (typeof FIELDS)[number];

/** ContactCore::hydrateState() `config`. */
export interface ContactConfig {
  nonce: string;
  restUrl: string;
  charLimit: number;
  /** ISO codes the phone widget does not offer (SenderPolicy). */
  excludedPhoneCountries: string[];
  phoneWidget: PhoneWidgetUrls;
  messages: {
    required: string;
    invalidEmail: string;
    invalidPhone: string;
    successTitle: string;
    successText: string;
    errorText: string;
  };
}

/** Hydrated by ContactCore::hydrateState(); the client declares none of it. */
export interface ContactServerState {
  config: ContactConfig;
  fields: Record<ContactField, string>;
  /** Each field's message, null while it is valid. */
  errors: Record<ContactField, string | null>;
  isSubmitting: boolean;
  /** The success popup. */
  showSuccess: boolean;
  /** The inline alert above Send. */
  serverError: string | null;
}

export interface ContactGetters {
  readonly charCount: number;
  /** "120/500" under the message. */
  readonly counterText: string;
  /** Each field's aria-invalid. */
  readonly invalid: Record<ContactField, boolean>;
  /** The status region's text: the success message while it shows, else "". */
  readonly statusText: string;
}

export type ContactState = ContactServerState & ContactGetters;

export interface ContactStore {
  state: ContactState;
  actions: typeof contactActions;
  callbacks: typeof contactCallbacks;
}

/** POST contact/v1/send: ContactController::send(). */
export interface SendResponse {
  message: string;
}
