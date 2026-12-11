/**
 * Single Opportunity Store — the heart's action, and the store's types
 *
 * Markup: template-parts/control-favorites.php. tests/ts imports this
 * module, not single-opportunity-store.ts.
 *
 * File: inc/launchpad/Assets/single-opportunity/actions.ts
 */
import { getContext, store, withSyncEvent } from "@wordpress/interactivity";
import type { SyncAwareAction } from "../../../shared/Assets/store-utils.ts";
import { favoritesStore, popupStore } from "../../../shared/Assets/stores.ts";

/** LaunchpadCore::enqueueFrontendStore(). */
export interface SingleOpportunityState {
  isUserLoggedIn: boolean;
  /** Only published posts can be favorited. */
  canFavorite: boolean;
  isFavorite: boolean;
}

/** data-wp-context on the control: the post id. */
interface ControlContext {
  id: number;
}

export interface SingleOpportunityStore {
  state: SingleOpportunityState;
  actions: { toggle: SyncAwareAction };
}

export const singleOpportunityStore = () =>
  store<SingleOpportunityStore>("starwishx/opportunities");

export const singleOpportunityActions: SingleOpportunityStore["actions"] = {
  /**
   * A click on the heart's checkbox - directly, via its label, or Space.
   * withSyncEvent because the guards cancel the click: the box must not
   * tick when nothing is saved. Otherwise the browser ticks it, and the
   * state agrees.
   */
  toggle: withSyncEvent(async (event: Event): Promise<void> => {
    const { id } = getContext<Partial<ControlContext>>();
    if (!id) return;

    const { state } = singleOpportunityStore();

    // Published-only guard
    if (!state.canFavorite) {
      event.preventDefault();
      return;
    }

    // Guest guard: show the auth popup instead
    if (!state.isUserLoggedIn) {
      event.preventDefault();
      popupStore().actions.open();
      return;
    }

    // Optimistic local update (both control instances read the same state)
    state.isFavorite = !state.isFavorite;

    // Sync with favorites store (API call + global myFavoriteIds)
    await favoritesStore().actions.toggle(id);

    // The favorites store puts its list back when saving fails: follow it,
    // or the heart would keep the unsaved change.
    const ids = favoritesStore().state.myFavoriteIds ?? [];
    state.isFavorite = ids.some((saved) => Number(saved) === id);
  }),
};
