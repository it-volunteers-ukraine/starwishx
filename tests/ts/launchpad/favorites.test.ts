/**
 * The Launchpad's Favorites panel: Remove keeps focus on the page, says
 * what happened, and gives focus back when saving fails; the empty state
 * shows once every card is removed.
 *
 * Where focus goes (favorites/focus.ts) walks the rendered list, which
 * these node tests don't have: it is mocked, and checked in a browser.
 *
 * File: tests/ts/launchpad/favorites.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { favoritesActions } from "../../../inc/launchpad/Assets/favorites/actions.ts";
import { favoritesPanelGetters } from "../../../inc/launchpad/Assets/favorites/getters.ts";
import type {
  FavoriteItem,
  FavoritesPanelData,
  LaunchpadState,
  LoadedPanel,
} from "../../../inc/launchpad/Assets/types.ts";
import { extendState } from "../../../inc/shared/Assets/store-utils.ts";
import type { FavoritesStore } from "../../../inc/shared/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

const moveFocusFromCard = vi.hoisted(() =>
  vi.fn<(button: HTMLElement) => void>(),
);
vi.mock("../../../inc/launchpad/Assets/favorites/focus.ts", () => ({
  moveFocusFromCard,
}));

let panel: LoadedPanel<FavoritesPanelData>;
let favorites: FavoritesStore["state"];
let button: HTMLElement;
let focus: ReturnType<typeof vi.fn<() => void>>;

const toggle = vi.fn<FavoritesStore["actions"]["toggle"]>();
const card = (id: number): FavoriteItem => ({ id, title: `Card ${id}` });

/** The launchpad state, as far as the panel reads it. */
const launchpadState = (): LaunchpadState =>
  // Only state.panels.favorites is read: the rest of the store is irrelevant here.
  extendState(
    { panels: { favorites: panel } },
    favoritesPanelGetters,
  ) as unknown as LaunchpadState;

beforeEach(() => {
  // As FavoritesPanel::getInitialState() and StateAggregator hydrate it.
  panel = {
    _loaded: true,
    isLoading: false,
    isSaving: false,
    error: null,
    items: [card(7), card(8)],
    total: 2,
    page: 1,
    perPage: 20,
    totalPages: 1,
    hasMore: false,
    notice: "",
    messages: {
      removed: "%s removed from favorites.",
      removeFailed: "%s could not be removed from favorites. Please try again.",
    },
  };
  favorites = { myFavoriteIds: [7, 8] };
  fake.stores.set("launchpad", launchpadState());
  fake.stores.set("favorites", favorites);
  toggle.mockReset();
  moveFocusFromCard.mockReset();
  fake.actions.set("favorites", { toggle });
  focus = vi.fn<() => void>();
  button = Object.assign(new HTMLElement(), { focus });
  fake.ref = button;
  fake.context = { item: card(7) };
});

describe("Remove", () => {
  it("moves focus off the card before it hides, and says it's removed", async () => {
    toggle.mockImplementation(async (id) => {
      expect(id).toBe(7);
      // Focus left before the list changed.
      expect(moveFocusFromCard).toHaveBeenCalledWith(button);
      favorites.myFavoriteIds = [8];
    });

    await favoritesActions.remove();

    expect(toggle).toHaveBeenCalledOnce();
    expect(panel.notice).toBe("Card 7 removed from favorites.");
    expect(panel.error).toBeNull();
    expect(focus).not.toHaveBeenCalled();
  });

  it("gives focus back and shows the error when saving fails", async () => {
    // The favorites store puts the id back.
    await favoritesActions.remove();

    expect(panel.error).toBe(
      "Card 7 could not be removed from favorites. Please try again.",
    );
    expect(panel.notice).toBe("");
    expect(focus).toHaveBeenCalledOnce();
  });

  it("clears an earlier error", async () => {
    panel.error = "Earlier";
    toggle.mockImplementation(async () => {
      favorites.myFavoriteIds = [8];
    });

    await favoritesActions.remove();

    expect(panel.error).toBeNull();
  });

  it("does nothing outside a card", async () => {
    fake.context = {};
    await favoritesActions.remove();
    expect(toggle).not.toHaveBeenCalled();
    expect(moveFocusFromCard).not.toHaveBeenCalled();
  });
});

describe("the empty state", () => {
  const hidden = (): boolean => launchpadState().shouldHideFavoritesEmpty;

  it("stays hidden while a card is a favorite", () => {
    favorites.myFavoriteIds = [8];
    expect(hidden()).toBe(true);
  });

  it("shows once every card is removed", () => {
    favorites.myFavoriteIds = [];
    expect(hidden()).toBe(false);
  });

  it("stays hidden while more pages wait", () => {
    favorites.myFavoriteIds = [];
    panel.hasMore = true;
    expect(hidden()).toBe(true);
  });

  it("stays hidden while loading", () => {
    panel.isLoading = true;
    expect(hidden()).toBe(true);
  });
});
