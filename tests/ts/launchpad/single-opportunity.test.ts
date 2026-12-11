/**
 * The heart on a single opportunity or project page
 * (template-parts/control-favorites.php): it follows what was actually
 * saved, and a click that saves nothing is cancelled.
 *
 * File: tests/ts/launchpad/single-opportunity.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import {
  singleOpportunityActions,
  type SingleOpportunityState,
} from "../../../inc/launchpad/Assets/single-opportunity/actions.ts";
import type { FavoritesStore } from "../../../inc/shared/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

let state: SingleOpportunityState;
let favorites: FavoritesStore["state"];

const open = vi.fn<() => void>();
const toggle = vi.fn<FavoritesStore["actions"]["toggle"]>();

beforeEach(() => {
  // As LaunchpadCore::enqueueFrontendStore() hydrates it.
  state = { isUserLoggedIn: true, canFavorite: true, isFavorite: false };
  favorites = { myFavoriteIds: [1] };
  fake.stores.set("starwishx/opportunities", state);
  fake.stores.set("favorites", favorites);
  open.mockReset();
  toggle.mockReset();
  fake.actions.set("popup", { open });
  fake.actions.set("favorites", { toggle });
  fake.context = { id: 7 };
});

/**
 * Click the heart. withSyncEvent() types the action as `Function`, so the
 * call is typed here.
 */
async function clickHeart(): Promise<Event> {
  const event = new Event("click", { cancelable: true });
  const done: unknown = singleOpportunityActions.toggle(event);
  await done;
  return event;
}

describe("heart", () => {
  it("flips at once, and stays when saved", async () => {
    toggle.mockImplementation(async (id) => {
      expect(id).toBe(7);
      expect(state.isFavorite).toBe(true);
      favorites.myFavoriteIds = [1, 7];
    });
    const event = await clickHeart();
    expect(toggle).toHaveBeenCalledOnce();
    expect(state.isFavorite).toBe(true);
    // Not cancelled: the browser ticks the checkbox.
    expect(event.defaultPrevented).toBe(false);
  });

  // The favorites store's toggle() puts its list back, so nothing changes.
  it.each([
    ["adding", false, [1]],
    ["removing", true, [1, 7]],
  ])("flips back when %s isn't saved", async (_name, favorite, ids) => {
    state.isFavorite = favorite;
    favorites.myFavoriteIds = ids;
    await clickHeart();
    expect(state.isFavorite).toBe(favorite);
  });

  it("shows a guest the login popup and changes nothing", async () => {
    state.isUserLoggedIn = false;
    const event = await clickHeart();
    expect(open).toHaveBeenCalledOnce();
    expect(toggle).not.toHaveBeenCalled();
    expect(state.isFavorite).toBe(false);
    // Cancelled, so the checkbox doesn't tick.
    expect(event.defaultPrevented).toBe(true);
  });

  it("does nothing on a post that can't be favorited", async () => {
    state.canFavorite = false;
    const event = await clickHeart();
    expect(toggle).not.toHaveBeenCalled();
    expect(open).not.toHaveBeenCalled();
    expect(event.defaultPrevented).toBe(true);
  });

  it("does nothing without a post id", async () => {
    fake.context = {};
    await clickHeart();
    expect(toggle).not.toHaveBeenCalled();
    expect(state.isFavorite).toBe(false);
  });
});
