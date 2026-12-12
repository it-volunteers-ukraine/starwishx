/**
 * Launchpad Dashboard Favorites Getters
 *
 * 'this' is the launchpad state proxy (ThisType below).
 *
 * File: inc/launchpad/Assets/favorites/getters.ts
 */
import { getContext } from "@wordpress/interactivity";
import { favoritesStore } from "../stores.ts";
import type {
  FavoriteItem,
  FavoritesGetters,
  ItemContext,
  LaunchpadState,
} from "../types.ts";
import { loadedPanel } from "../utils.ts";

export const favoritesPanelGetters = {
  /** Is the card in context among the user's favorites (favorites store)? */
  get isCurrentItemFavorite(): boolean {
    const { item } = getContext<Partial<ItemContext<FavoriteItem>>>();
    const id = Number(item?.id);
    if (!id) return false;
    // Number(): the ids may arrive as strings.
    const ids = favoritesStore().state.myFavoriteIds ?? [];
    return ids.some((favId) => Number(favId) === id);
  },

  /**
   * Hide the empty state while loading, while a card is still a favorite
   * (Remove hides the others), or while more pages wait to be loaded.
   */
  get shouldHideFavoritesEmpty(): boolean {
    const panel = this.panels.favorites;
    if (!panel) return false;
    if (panel.isLoading) return true;
    const loaded = loadedPanel(this, "favorites");
    if (!loaded) return false;
    if (loaded.hasMore) return true;
    const ids = favoritesStore().state.myFavoriteIds ?? [];
    return loaded.items.some((item) =>
      ids.some((favId) => Number(favId) === Number(item.id)),
    );
  },
} satisfies FavoritesGetters & ThisType<LaunchpadState>;
