/**
 * Menu Store - Interactivity API
 *
 * The header's login popup: a guest who follows a link that needs an
 * account (the menu items with "Auth gate" on, the hero's "add" link) gets
 * the popup in header.php instead of the page. Enqueued for guests only.
 *
 * No state is declared here: MenuCore::enqueueAssets() hydrates it, and
 * store() merges client state over the server's.
 *
 * The logic is in menu/ (tests/ts imports that, not this file).
 *
 * File: inc/menu/Assets/menu-store.ts
 */
import { store } from "@wordpress/interactivity";
import { menuActions } from "./menu/actions.ts";
import { menuCallbacks } from "./menu/callbacks.ts";
import type { MenuStore } from "./stores.ts";

store<MenuStore>("menu", { actions: menuActions, callbacks: menuCallbacks });
