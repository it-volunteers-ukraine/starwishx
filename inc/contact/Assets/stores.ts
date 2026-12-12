/**
 * Contact Store — Typed store accessor
 *
 * store("contact") with no store part returns the registered store; this
 * gives it its type.
 *
 * File: inc/contact/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
import type { ContactStore } from "./types.ts";

export const contactStore = () => store<ContactStore>("contact");
