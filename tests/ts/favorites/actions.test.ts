/**
 * The favorites store's toggle: the list changes at once, follows a failed
 * save back, and nothing is sent without an id or for a guest.
 *
 * File: tests/ts/favorites/actions.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { favoritesActions } from "../../../inc/favorites/Assets/favorites/actions.ts";
import type { FavoritesStore } from "../../../inc/shared/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

const REST_URL = "https://site.test/wp-json/favorites/v1/";
const toggle = (target: number | Event) => favoritesActions.toggle(target);

const fetchMock = vi.fn<typeof fetch>();
let state: FavoritesStore["state"];

const json = (body: unknown, init: ResponseInit = {}) =>
  new Response(JSON.stringify(body), init);

const saved = (isFavorite: boolean, init?: ResponseInit) =>
  json({ success: true, isFavorite }, init);

/** As if the event's element carries `data`. */
function clicked(data: Record<string, string>): Event {
  const element = new HTMLElement();
  Object.assign(element.dataset, data);
  fake.ref = element;
  return new Event("click");
}

beforeEach(() => {
  state = {
    myFavoriteIds: [1, 2],
    config: { nonce: "nonce-1", restUrl: REST_URL },
  };
  fake.stores.set("favorites", state);
  fake.ref = null;
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("toggle", () => {
  it("adds at once, before the server answers", async () => {
    const { promise, resolve } = Promise.withResolvers<Response>();
    fetchMock.mockReturnValueOnce(promise);

    const done = toggle(3);
    expect(state.myFavoriteIds).toEqual([1, 2, 3]);

    resolve(saved(true));
    await done;
    expect(state.myFavoriteIds).toEqual([1, 2, 3]);
  });

  it("removes a favorite", async () => {
    fetchMock.mockResolvedValueOnce(saved(false));
    await toggle(1);
    expect(state.myFavoriteIds).toEqual([2]);
  });

  it("starts the list when none was hydrated", async () => {
    delete state.myFavoriteIds;
    fetchMock.mockResolvedValueOnce(saved(true));
    await toggle(3);
    expect(state.myFavoriteIds).toEqual([3]);
  });

  it("posts to the toggle route and keeps the refreshed nonce", async () => {
    fetchMock.mockResolvedValueOnce(
      saved(true, { headers: { "X-WP-Nonce": "nonce-2" } }),
    );
    await toggle(3);

    expect(fetchMock).toHaveBeenCalledExactlyOnceWith(
      `${REST_URL}favorites/toggle/3`,
      expect.objectContaining({
        method: "POST",
        headers: expect.objectContaining({ "X-WP-Nonce": "nonce-1" }),
      }),
    );
    expect(state.config?.nonce).toBe("nonce-2");
  });

  it("takes the id from the clicked element's data-id", async () => {
    fetchMock.mockResolvedValueOnce(saved(false));
    await toggle(clicked({ id: "2" }));
    expect(state.myFavoriteIds).toEqual([1]);
  });
});

describe("toggle that isn't saved", () => {
  const failures: [string, () => Promise<Response>][] = [
    [
      "an error status",
      async () => json({ code: "rate_limited" }, { status: 429 }),
    ],
    ["no connection", () => Promise.reject(new TypeError("Failed to fetch"))],
    ["a 200 that isn't JSON", async () => new Response("<html></html>")],
    ["a 200 without isFavorite", async () => json({ success: true })],
  ];

  it.each(failures)("puts the list back: %s", async (_name, respond) => {
    fetchMock.mockImplementation(respond);

    await toggle(3);
    expect(state.myFavoriteIds).toEqual([1, 2]);

    // The order is the list's own business; what's in it isn't.
    await toggle(1);
    expect(state.myFavoriteIds?.toSorted()).toEqual([1, 2]);
  });
});

describe("toggle with nothing to save", () => {
  it.each<Record<string, string>>([{}, { id: "" }, { id: "abc" }])(
    "ignores a click without an id: %o",
    async (data) => {
      await toggle(clicked(data));
      expect(fetchMock).not.toHaveBeenCalled();
      expect(state.myFavoriteIds).toEqual([1, 2]);
    },
  );

  it("sends nothing for a guest", async () => {
    const guest: FavoritesStore["state"] = {};
    fake.stores.set("favorites", guest);
    await toggle(3);
    expect(fetchMock).not.toHaveBeenCalled();
    expect(guest).toEqual({});
  });
});
