/**
 * Social Share Store - Interactivity API
 *
 * The Share popover on the single opportunity, news and project pages
 * (template-parts/social-share.php). Each popover's own state is in its
 * data-wp-context.
 *
 * No state is declared here: SocialShareCore::enqueueAssets() hydrates
 * it, and store() merges client state over the server's.
 *
 * The logic is in share/ (tests/ts imports that, not this file).
 *
 * File: inc/social-share/Assets/social-share-store.ts
 */
import { store } from "@wordpress/interactivity";
import { shareActions } from "./share/actions.ts";
import type { SocialShareStore } from "./stores.ts";

store<SocialShareStore>("social-share", { actions: shareActions });
