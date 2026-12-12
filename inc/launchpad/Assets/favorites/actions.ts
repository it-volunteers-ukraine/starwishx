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

/** GET favorites - FavoritesController::getFavorites() (inc/favorites). */
interface FavoritesPage {
  items: FavoriteItem[];
  total: number;
}

function isFavoritesPage(value: unknown): value is FavoritesPage {
  return (
    isRecord(value) &&
    Array.isArray(value.items) &&
    typeof value.total === "number"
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
   * doesn't. Once saved, the card leaves the list, so Load more starts
   * after the cards still shown. When saving fails the card comes back,
   * and so does focus.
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
      p.items = p.items.filter((card) => Number(card.id) !== id);
      p.total = Math.max(0, p.total - 1);
      p.notice = withTitle(p.messages.removed, item.title);
    }
  },

  /**
   * Load more: the favorites after the cards shown. By offset, not page
   * number - removing a card takes it out of p.items and out of the
   * server's list alike, so page 2 would skip a favorite for each one
   * removed. A card whose removal is still saving doesn't count either
   * (it's out of myFavoriteIds already); if that save fails, or a favorite
   * added in another tab shifts the list, a card already shown comes back,
   * and isn't added twice.
   */
  async loadMore(): Promise<void> {
    const p = loadedPanel(launchpadStore().state, "favorites");
    const restUrl = favoritesStore().state.config?.restUrl;
    if (!p || p.isLoading || !restUrl) return;

    p.isLoading = true;
    try {
      const ids = favoritesStore().state.myFavoriteIds ?? [];
      const offset = p.items.filter((card) =>
        ids.some((favId) => Number(favId) === Number(card.id)),
      ).length;
      const data = await fetchJson(
        `${restUrl}favorites?offset=${offset}&per_page=${p.perPage}`,
        isFavoritesPage,
      );
      if (data) {
        const shown = new Set(p.items.map((card) => Number(card.id)));
        const added = data.items.filter((card) => !shown.has(Number(card.id)));
        p.items = [...p.items, ...added];
        p.total = data.total;
        p.hasMore = offset + added.length < data.total;
      }
    } catch (error) {
      p.error = apiErrorMessage(error);
    } finally {
      p.isLoading = false;
    }
  },
};
