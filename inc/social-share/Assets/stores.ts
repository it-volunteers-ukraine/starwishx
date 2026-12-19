/**
 * Social Share Store - Types and typed store accessor
 *
 * store("social-share") with no store part returns the registered store;
 * this gives it its type.
 *
 * File: inc/social-share/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
import type { shareActions } from "./share/actions.ts";

/** Hydrated by SocialShareCore::hydrateState(); the client declares none of it. */
export interface SocialShareState {
  config: { statusTimeoutMs: number };
  i18n: { copiedLabel: string; copyFailed: string };
}

/** One popover's data-wp-context (template-parts/social-share.php). */
export interface ShareContext {
  isOpen: boolean;
  showStatus: boolean;
  statusText: string;
  shareUrl: string;
  /** The timer that clears the status text. */
  _timeoutId: number | null;
}

export interface SocialShareStore {
  state: SocialShareState;
  actions: typeof shareActions;
}

export const socialShareStore = () => store<SocialShareStore>("social-share");
