/**
 * Favorites Domain Store
 * Namespace: favorites
 *
 * The user's favorites and the one action that changes them. The hearts
 * belong to other stores (listing, projects, single opportunity), which
 * check for a guest and then call toggle(); only the Launchpad's Remove
 * button calls it from the markup.
 *
 * No state is declared here: FavoritesCore hydrates it for logged-in users,
 * and store() merges client state over the server's, so a default
 * `myFavoriteIds: []` would wipe their favorites. Guests have none: read it
 * as `state.myFavoriteIds ?? []`.
 *
 * File: inc/favorites/Assets/favorites-store.ts
 */
import { getElement, store } from "@wordpress/interactivity";
import { isRecord, nonceFetch } from "../../shared/Assets/store-utils.ts";
import {
  favoritesStore,
  type FavoritesStore,
} from "../../shared/Assets/stores.ts";

/** POST favorites/toggle/{id}: FavoritesController::toggleFavorite() */
interface ToggleResponse {
  isFavorite: boolean;
}

const isToggleResponse = (data: unknown): data is ToggleResponse =>
  isRecord(data) && typeof data.isFavorite === "boolean";

/** The post id on the clicked element (data-id); NaN without one. */
const clickedId = (): number => Number(getElement().ref?.dataset.id);

/** Put `id` in the user's favorites, or take it out. */
function setFavorite(id: number, favorite: boolean): void {
  const { state } = favoritesStore();
  const others = (state.myFavoriteIds ?? []).filter((favId) => favId !== id);
  state.myFavoriteIds = favorite ? [...others, id] : others;
}

export const favoritesActions = {
  /**
   * Add or remove a favorite: the id from another store, or the event of an
   * element with a data-id. The list changes at once and is put back when
   * saving fails, so callers can await this and then follow the list.
   */
  async toggle(target: number | Event): Promise<void> {
    const id = typeof target === "number" ? target : clickedId();
    if (!id) return;

    const { state } = favoritesStore();
    const { config } = state;
    if (!config) {
      console.error("Favorites: not hydrated, is the user logged in?");
      return;
    }

    const wasFavorite = (state.myFavoriteIds ?? []).includes(id);
    setFavorite(id, !wasFavorite);

    try {
      await nonceFetch(
        config,
        `${config.restUrl}favorites/toggle/${id}`,
        isToggleResponse,
        { method: "POST" },
      );
    } catch (error) {
      console.error("Favorite toggle failed:", error);
      setFavorite(id, wasFavorite);
    }
  },
} satisfies FavoritesStore["actions"];

store<FavoritesStore>("favorites", { actions: favoritesActions });
