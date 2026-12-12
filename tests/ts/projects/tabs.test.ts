/**
 * The project page's store: its tabs, and the hearts on the opportunity
 * cards, which must follow what was actually saved.
 *
 * File: tests/ts/projects/tabs.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { tabActions } from "../../../inc/projects/Assets/tabs/actions.ts";
import { tabGetters } from "../../../inc/projects/Assets/tabs/getters.ts";
import type {
  ProjectCard,
  ProjectsServerState,
  ProjectsState,
} from "../../../inc/projects/Assets/types.ts";
import { extendState } from "../../../inc/shared/Assets/store-utils.ts";
import type { FavoritesStore } from "../../../inc/shared/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

let state: ProjectsState;
let favorites: FavoritesStore["state"];
let card: ProjectCard;

const open = vi.fn<() => void>();
const toggle = vi.fn<FavoritesStore["actions"]["toggle"]>();

beforeEach(() => {
  card = {
    id: 7,
    title: "Opportunity 7",
    url: "https://site.test/opportunity/7/",
    excerpt: "",
    thumbnail: "",
    date: "12.12.2026",
    isFavorite: false,
  };
  // As StateAggregator::aggregate() hydrates it.
  const server: ProjectsServerState = {
    activeTab: "about",
    isUserLoggedIn: true,
    opportunities: [card],
    ngos: [],
    counts: { opportunities: 1, ngos: 0 },
  };
  state = extendState(server, tabGetters);
  favorites = { myFavoriteIds: [1] };
  fake.stores.set("starwishx/projects", state);
  fake.stores.set("favorites", favorites);
  open.mockReset();
  toggle.mockReset();
  fake.actions.set("popup", { open });
  fake.actions.set("favorites", { toggle });
  fake.context = { item: card };
  fake.ref = null;
});

/** Click a tab button whose data-tab is `tab`. */
function clickTab(tab?: string): void {
  const button = new HTMLElement();
  if (tab !== undefined) button.dataset.tab = tab;
  fake.ref = button;
  tabActions.switchTab();
}

/**
 * Click the heart. withSyncEvent() types the action as `Function`, so the
 * call is typed here.
 */
async function clickHeart(): Promise<Event> {
  const event = new Event("click", { cancelable: true });
  const done: unknown = tabActions.toggleFavorite(event);
  await done;
  return event;
}

describe("tabs", () => {
  it.each([
    ["about", [true, false, false]],
    ["opportunities", [false, true, false]],
    ["ngos", [false, false, true]],
  ] as const)("opens %s", (tab, active) => {
    clickTab(tab);
    expect([
      state.isAboutActive,
      state.isOpportunitiesActive,
      state.isNgosActive,
    ]).toEqual(active);
  });

  it("ignores an unknown or missing tab", () => {
    clickTab("ngos");
    clickTab("nope");
    clickTab();
    expect(state.activeTab).toBe("ngos");
  });

  it("counts the cards", () => {
    expect([state.opportunitiesCount, state.ngosCount]).toEqual([1, 0]);
  });
});

describe("hearts", () => {
  it("flips at once, and stays when saved", async () => {
    toggle.mockImplementation(async (id) => {
      expect(id).toBe(7);
      expect(state.isFavorited).toBe(true);
      favorites.myFavoriteIds = [1, 7];
    });
    await clickHeart();
    expect(toggle).toHaveBeenCalledOnce();
    expect(state.isFavorited).toBe(true);
  });

  it("removes a favorite", async () => {
    card.isFavorite = true;
    favorites.myFavoriteIds = [1, 7];
    toggle.mockImplementation(async () => {
      favorites.myFavoriteIds = [1];
    });
    await clickHeart();
    expect(state.isFavorited).toBe(false);
  });

  // The favorites store's toggle() puts its list back, so nothing changes.
  it.each([
    ["adding", false, [1]],
    ["removing", true, [1, 7]],
  ])("flips back when %s isn't saved", async (_name, favorite, ids) => {
    card.isFavorite = favorite;
    favorites.myFavoriteIds = ids;
    await clickHeart();
    expect(state.isFavorited).toBe(favorite);
  });

  it("shows a guest the login popup and changes nothing", async () => {
    state.isUserLoggedIn = false;
    const event = await clickHeart();
    expect(open).toHaveBeenCalledOnce();
    expect(toggle).not.toHaveBeenCalled();
    expect(state.isFavorited).toBe(false);
    // Cancelled, so the checkbox doesn't tick.
    expect(event.defaultPrevented).toBe(true);
  });

  it("lets a logged-in user's click tick the checkbox", async () => {
    const event = await clickHeart();
    expect(event.defaultPrevented).toBe(false);
  });

  it("does nothing outside a card", async () => {
    fake.context = {};
    await clickHeart();
    expect(toggle).not.toHaveBeenCalled();
    expect(open).not.toHaveBeenCalled();
    expect(state.isFavorited).toBe(false);
  });
});
