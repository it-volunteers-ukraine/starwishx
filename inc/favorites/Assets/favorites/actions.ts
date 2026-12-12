/**
 * Favorites Store — Actions
 *
 * File: inc/favorites/Assets/favorites/actions.ts
 */
import { isRecord, nonceFetch } from "../../../shared/Assets/store-utils.ts";
import {
  favoritesStore,
  type FavoritesStore,
} from "../../../shared/Assets/stores.ts";

/** POST / DELETE favorites/{id}: FavoritesController::addFavorite() / removeFavorite(). */
interface SaveResponse {
  isFavorite: boolean;
}

const isSaveResponse = (data: unknown): data is SaveResponse =>
  isRecord(data) && typeof data.isFavorite === "boolean";

/** Put `id` in the user's favorites, or take it out. */
function setFavorite(id: number, favorite: boolean): void {
  const { state } = favoritesStore();
  const others = (state.myFavoriteIds ?? []).filter((favId) => favId !== id);
  state.myFavoriteIds = favorite ? [...others, id] : others;
}

export const favoritesActions = {
  /**
   * Add or remove a favorite, the opposite of what this page shows. The
   * list changes at once and is put back when saving fails, so callers can
   * await this and then follow the list.
   *
   * The request says which (POST adds, DELETE removes), not "flip it": a
   * page open since before a change in another tab would otherwise undo
   * that change while showing the opposite. Both are idempotent, so a
   * stale page gets what it shows.
   */
  async toggle(id: number): Promise<void> {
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
      const saved = await nonceFetch(
        config,
        `${config.restUrl}favorites/${id}`,
        isSaveResponse,
        { method: wasFavorite ? "DELETE" : "POST" },
      );
      setFavorite(id, saved.isFavorite);
    } catch (error) {
      console.error("Favorite toggle failed:", error);
      setFavorite(id, wasFavorite);
    }
  },
} satisfies FavoritesStore["actions"];
