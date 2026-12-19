/**
 * Menu Store - Types and typed store accessor
 *
 * store("menu") with no store part returns the registered store; this
 * gives it its type.
 *
 * File: inc/menu/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
import type { menuActions } from "./menu/actions.ts";
import type { menuCallbacks } from "./menu/callbacks.ts";

/** Hydrated by MenuCore::enqueueAssets(); the client declares none of it. */
export interface MenuState {
  showAuthPopup: boolean;
}

export interface MenuStore {
  state: MenuState;
  actions: typeof menuActions;
  callbacks: typeof menuCallbacks;
}

export const menuStore = () => store<MenuStore>("menu");
