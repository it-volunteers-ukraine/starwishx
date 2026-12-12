/**
 * Contact Store — Getters
 *
 * Mixed into the client state with extendState(), so `this` is the reactive
 * state.
 *
 * File: inc/contact/Assets/contact/getters.ts
 */
import type { ContactGetters, ContactState } from "../types.ts";

/** ContactCore::MESSAGE_MAX_LENGTH, should the config lack it. */
const DEFAULT_CHAR_LIMIT = 500;

export const contactGetters = {
  get charCount(): number {
    return this.fields.message.length;
  },

  get counterText(): string {
    return `${this.charCount}/${this.config.charLimit || DEFAULT_CHAR_LIMIT}`;
  },
} satisfies ThisType<ContactState> & ContactGetters;
