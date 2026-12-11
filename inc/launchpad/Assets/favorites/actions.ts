/**
 * Favorites Actions for Main Launchpad Store
 *
 * The Favorites panel: Remove, and pagination. The favorites list itself
 * changes in the favorites store (inc/favorites/Assets/favorites/actions.ts).
 *
 * File: inc/launchpad/Assets/favorites/actions.ts
 */
import { getContext, getElement } from "@wordpress/interactivity";
import { isRecord } from "../../../shared/Assets/store-utils.ts";
import { favoritesStore, launchpadStore } from "../stores.ts";
import type { FavoriteItem, ItemContext } from "../types.ts";
import { apiErrorMessage, fetchJson, focus, loadedPanel } from "../utils.ts";
import { moveFocusFromCard } from "./focus.ts";

/** GET favorites - FavoritesController (inc/favorites). */
interface FavoritesPage {
  items: FavoriteItem[];
  total: number;
  total_pages: number;
}

function isFavoritesPage(value: unknown): value is FavoritesPage {
  return (
    isRecord(value) &&
    Array.isArray(value.items) &&
    typeof value.total === "number" &&
    typeof value.total_pages === "number"
  );
}

/** A panel message with the card title in place of %s. */
const withTitle = (message: string, title: string): string =>
  message.replace("%s", title);

export const favoritesActions = {
  /**
   * A card's Remove button. Removing hides the card, and with it the
   * focused button: focus moves to a neighbour first (focus.ts), and the
   * status region says what happened, since the newly focused button
   * doesn't. When saving fails the card comes back, and so does focus.
   */
  async remove(): Promise<void> {
    const p = loadedPanel(launchpadStore().state, "favorites");
    const { item } = getContext<Partial<ItemContext<FavoriteItem>>>();
    const button = getElement().ref;
    const id = Number(item?.id);
    if (!p || !item || !id || !button) return;

    p.error = null;
    moveFocusFromCard(button);

    await favoritesStore().actions.toggle(id);

    const ids = favoritesStore().state.myFavoriteIds ?? [];
    if (ids.some((favId) => Number(favId) === id)) {
      p.error = withTitle(p.messages.removeFailed, item.title);
      focus(button);
    } else {
      p.notice = withTitle(p.messages.removed, item.title);
    }
  },

  /**
   * Load more favorites (pagination in Favorites panel)
   */
  async loadMore(): Promise<void> {
    const p = loadedPanel(launchpadStore().state, "favorites");
    const restUrl = favoritesStore().state.config?.restUrl;
    if (!p || p.isLoading || !restUrl) return;

    p.isLoading = true;
    try {
      const nextPage = p.page + 1;
      const data = await fetchJson(
        `${restUrl}favorites?page=${nextPage}&per_page=${p.perPage}`,
        isFavoritesPage,
      );
      if (data) {
        p.items = [...p.items, ...data.items];
        p.page = nextPage;
        p.total = data.total;
        p.totalPages = data.total_pages;
        p.hasMore = nextPage < data.total_pages;
      }
    } catch (error) {
      p.error = apiErrorMessage(error);
    } finally {
      p.isLoading = false;
    }
  },
};
