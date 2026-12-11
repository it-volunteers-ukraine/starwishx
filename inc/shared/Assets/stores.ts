/**
 * Shared Store Accessors (TypeScript)
 *
 * Typed handles on the stores other modules own, for the parts the
 * TypeScript stores use. store(namespace) with no store part returns the
 * store already registered under that namespace; the accessor gives it its
 * type. Grow an interface when a caller needs more of its store.
 *
 * File: inc/shared/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";

/** inc/favorites/Assets/favorites-store.ts, hydrated by FavoritesCore. */
export interface FavoritesStore {
  // Hydrated for logged-in users only: for guests it's empty.
  state: {
    myFavoriteIds?: number[];
    config?: { nonce: string; restUrl: string };
  };
  actions: {
    /** A post id, or the event of an element with a data-id. */
    toggle(target: number | Event): Promise<void>;
  };
}

/** The shared login popup (inc/shared/Assets/popup-store.js). */
export interface PopupStore {
  actions: {
    open(): void;
  };
}

export const favoritesStore = () => store<FavoritesStore>("favorites");

export const popupStore = () => store<PopupStore>("popup");
