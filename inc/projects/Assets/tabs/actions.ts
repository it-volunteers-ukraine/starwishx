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
   * A click on a card's favorites checkbox - directly, via its label, or
   * Space. withSyncEvent because a guest's click is cancelled: the box must
   * not tick when nothing was saved - same as listing-store.ts.
   */
  toggleFavorite: withSyncEvent(async (event: Event): Promise<void> => {
    const { item } = getContext<Partial<CardContext>>();
    if (!item?.id) return;

    // Guest guard: show auth popup instead of toggling
    if (!projectsStore().state.isUserLoggedIn) {
      event.preventDefault();
      popupStore().actions.open();
      return;
    }

    // Optimistic local update: the browser has ticked the box, this agrees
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
