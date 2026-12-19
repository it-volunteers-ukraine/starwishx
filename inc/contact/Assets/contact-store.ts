/**
 * Contact Form — Interactivity API Store
 *
 * Registers the 'contact' namespace for template-parts/contact-section.php
 * (the contact page and the [starwish_contact] shortcode).
 *
 * State is hydrated by ContactCore::hydrateState(): config, fields, errors
 * and the flags. None of it has a client default - store() merges client
 * state over the server's, so a default would replace it. The client adds
 * the getters. data-wp-init="callbacks.initPhone" loads intlTelInput and
 * puts it on the phone input once the visitor is near.
 *
 * The logic is in contact/ (tests/ts imports those, not this file).
 *
 * File: inc/contact/Assets/contact-store.ts
 */
import { store } from "@wordpress/interactivity";
import { extendState } from "../../shared/Assets/store-utils.ts";
import { contactActions } from "./contact/actions.ts";
import { contactCallbacks } from "./contact/callbacks.ts";
import { contactGetters } from "./contact/getters.ts";
import type { ContactStore } from "./types.ts";

store<ContactStore>("contact", {
  state: extendState({}, contactGetters),
  actions: contactActions,
  callbacks: contactCallbacks,
});
