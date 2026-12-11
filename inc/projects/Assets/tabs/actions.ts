/**
 * Projects Store — Tab Actions
 *
 * Switching tabs, and the hearts on the opportunity cards.
 *
 * File: inc/projects/Assets/tabs/actions.ts
 */
import {
  getContext,
  getElement,
  withSyncEvent,
} from "@wordpress/interactivity";
import { isKeyOf } from "../../../shared/Assets/store-utils.ts";
import { favoritesStore, popupStore, projectsStore } from "../stores.ts";
import { TABS, type CardContext, type ProjectsActions } from "../types.ts";

export const tabActions: ProjectsActions = {
  /** Open the tab the clicked button names (data-tab). */
  switchTab(): void {
    const tab = getElement().ref?.dataset.tab;
    if (isKeyOf(TABS, tab)) projectsStore().state.activeTab = tab;
  },

  /**
   * The heart on a card. withSyncEvent: the heart sits inside the card's
   * link, so the click is cancelled to keep it from opening.
   */
  toggleFavorite: withSyncEvent(async (event?: Event): Promise<void> => {
    event?.preventDefault();

    const { item } = getContext<Partial<CardContext>>();
    if (!item?.id) return;

    // Guest guard: show auth popup instead of toggling
    if (!projectsStore().state.isUserLoggedIn) {
      popupStore().actions.open();
      return;
    }

    // Optimistic local update
    item.isFavorite = !item.isFavorite;

    // Delegate to favorites domain store
    await favoritesStore().actions.toggle(item.id);

    // The favorites store puts its list back when saving fails: follow it,
    // or the heart would keep the unsaved change.
    item.isFavorite = (favoritesStore().state.myFavoriteIds ?? []).some(
      (id) => Number(id) === Number(item.id),
    );
  }),
};
