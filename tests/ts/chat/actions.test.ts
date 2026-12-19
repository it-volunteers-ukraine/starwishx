/**
 * The chat store: the badge and the feed's texts, refresh and Load more,
 * and marking as read - at once, undone when saving fails.
 *
 * File: tests/ts/chat/actions.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { chatActions } from "../../../inc/chat/Assets/chat/actions.ts";
import { chatGetters } from "../../../inc/chat/Assets/chat/getters.ts";
import type {
  ActivityFeed,
  ActivityItem,
  ChatData,
} from "../../../inc/chat/Assets/types.ts";
import type { LoadedPanel } from "../../../inc/launchpad/Assets/types.ts";
import { extendState } from "../../../inc/shared/Assets/store-utils.ts";
import { fake } from "../support/interactivity.ts";

const REST_URL = "https://site.test/wp-json/chat/v1/";
const fetchMock = vi.fn<typeof fetch>();

const item = (id: number, more: Partial<ActivityItem> = {}): ActivityItem => ({
  id,
  type: "new_comment",
  isRead: false,
  actorName: "Actor",
  actorAvatar: "",
  postTitle: "Post",
  postUrl: "https://site.test/post/",
  commentExcerpt: "",
  rating: 0,
  createdAt: "2026-12-19 12:00:00",
  ...more,
});

const makeState = () => {
  const data: ChatData = {
    unreadCount: 2,
    isRefreshing: false,
    isLoadingMore: false,
    config: {
      nonce: "nonce-1",
      restUrl: REST_URL,
      messages: {
        loadError: "load error",
        markError: "mark error",
        newComment: "new comment",
        commentReply: "reply",
        opportunityPending: "pending",
        opportunityPublished: "published",
        opportunityReturnedToDraft: "returned",
        noActivity: "nothing",
        timeAgo: {
          justNow: "now",
          minutes: "%d min",
          hours: "%d hr",
          days: "%d days",
        },
      },
    },
  };
  return extendState(data, chatGetters);
};

let state: ReturnType<typeof makeState>;
let panel: LoadedPanel<ActivityFeed>;

const json = (body: unknown, init: ResponseInit = {}) =>
  new Response(JSON.stringify(body), init);

const ids = () => panel.items.map(({ id }) => id);
const readStates = () => panel.items.map(({ isRead }) => isRead);

beforeEach(() => {
  state = makeState();
  panel = {
    _loaded: true,
    isLoading: false,
    isSaving: false,
    error: null,
    items: [item(3), item(2, { isRead: true }), item(1)],
    total: 5,
    page: 1,
    totalPages: 2,
    hasMore: true,
  };
  fake.stores.set("chat", state);
  fake.stores.set("launchpad", { panels: { chat: panel } });
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
  vi.useFakeTimers();
});

describe("badge", () => {
  it.each([
    [0, "", false],
    [3, "3", true],
    [99, "99", true],
    [100, "99+", true],
  ])("%i unread shows %j", (count, text, hasUnread) => {
    state.unreadCount = count;
    expect(state.badgeText).toBe(text);
    expect(state.hasUnread).toBe(hasUnread);
  });
});

describe("feed", () => {
  it("reads the Launchpad's panel", () => {
    expect(state.panelItems).toHaveLength(3);
    expect(state.hasItems).toBe(true);
    expect(state.hasMoreItems).toBe(true);
  });

  it.each([
    ["outside the Launchpad", {}],
    ["before the panel is loaded", { panels: { chat: { _loaded: false } } }],
  ])("is empty %s", async (_name, launchpad) => {
    fake.stores.set("launchpad", launchpad);
    expect(state.panelItems).toEqual([]);
    expect(state.hasItems).toBe(false);
    expect(state.hasMoreItems).toBe(false);

    await chatActions.refresh();
    await chatActions.loadMore();
    await chatActions.markAllRead();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it.each([
    ["comment_reply", "reply"],
    ["opportunity_pending", "pending"],
    ["opportunity_published", "published"],
    ["opportunity_returned_to_draft", "returned"],
    ["anything_else", "new comment"],
  ])("says what happened: %s", (type, text) => {
    fake.context = { item: item(1, { type }) };
    expect(state.currentItemAction).toBe(text);
  });

  it.each([
    ["2026-12-19T12:00:30", "now"],
    ["2026-12-19T12:59:59", "59 min"],
    ["2026-12-19T13:00:00", "1 hr"],
    ["2026-12-20T11:59:59", "23 hr"],
    ["2026-12-22T12:00:00", "3 days"],
  ])("says how long ago: at %s", (now, text) => {
    vi.setSystemTime(new Date(now));
    fake.context = { item: item(1) };
    expect(state.currentItemTimeAgo).toBe(text);
  });
});

describe("refresh", () => {
  it("replaces the feed and the count", async () => {
    fetchMock.mockResolvedValueOnce(
      json({
        items: [item(4)],
        total: 1,
        page: 1,
        totalPages: 1,
        hasMore: false,
        unreadCount: 1,
      }),
    );
    const done = chatActions.refresh();
    expect(state.isRefreshing).toBe(true);
    // A second click while it runs sends nothing.
    await chatActions.refresh();
    await done;

    expect(fetchMock).toHaveBeenCalledExactlyOnceWith(
      `${REST_URL}activity`,
      expect.objectContaining({ method: "GET" }),
    );
    expect(ids()).toEqual([4]);
    expect(panel).toMatchObject({ total: 1, totalPages: 1, hasMore: false });
    expect(panel).not.toHaveProperty("unreadCount");
    expect(state.unreadCount).toBe(1);
    expect(state.isRefreshing).toBe(false);
  });

  it("shows the server's message for five seconds", async () => {
    fetchMock.mockResolvedValueOnce(
      json({ code: "rate_limited", message: "Too many" }, { status: 429 }),
    );
    await chatActions.refresh();
    expect(panel.error).toBe("Too many");
    expect(state.isRefreshing).toBe(false);

    vi.advanceTimersByTime(5000);
    expect(panel.error).toBeNull();
  });

  it("gives a newer error its own five seconds", async () => {
    fetchMock.mockRejectedValue(new TypeError("Failed to fetch"));
    await chatActions.refresh();
    expect(panel.error).toBe("load error");

    vi.advanceTimersByTime(4000);
    await chatActions.refresh();
    vi.advanceTimersByTime(4000);
    expect(panel.error).toBe("load error");
    vi.advanceTimersByTime(1000);
    expect(panel.error).toBeNull();
  });
});

describe("loadMore", () => {
  it("adds the next page, without items the feed already has", async () => {
    fetchMock.mockResolvedValueOnce(
      json({
        items: [item(1), item(0)],
        total: 6,
        page: 2,
        totalPages: 2,
        hasMore: false,
        unreadCount: 4,
      }),
    );
    await chatActions.loadMore();

    expect(fetchMock.mock.calls[0]?.[0]).toBe(`${REST_URL}activity?page=2`);
    expect(ids()).toEqual([3, 2, 1, 0]);
    expect(panel).toMatchObject({ page: 2, hasMore: false });
    expect(state.unreadCount).toBe(4);
    expect(state.isLoadingMore).toBe(false);
  });

  it("keeps the feed when it fails", async () => {
    fetchMock.mockResolvedValueOnce(new Response("<html></html>"));
    await chatActions.loadMore();
    expect(ids()).toEqual([3, 2, 1]);
    expect(panel).toMatchObject({ page: 1, error: "load error" });
    expect(state.isLoadingMore).toBe(false);
  });
});

describe("markItemRead", () => {
  const click = (clicked: ActivityItem) => {
    fake.context = { item: clicked };
    return chatActions.markItemRead();
  };

  it("marks at once, then takes the server's count", async () => {
    const clicked = item(3);
    fetchMock.mockResolvedValueOnce(json({ unreadCount: 7 }));
    const done = click(clicked);
    expect(clicked.isRead).toBe(true);
    expect(state.unreadCount).toBe(1);

    await done;
    expect(state.unreadCount).toBe(7);
    expect(fetchMock).toHaveBeenCalledExactlyOnceWith(
      `${REST_URL}activity/3/read`,
      expect.objectContaining({ method: "POST" }),
    );
  });

  it("sends nothing for a read item", async () => {
    await click(item(2, { isRead: true }));
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("is undone when saving fails", async () => {
    const clicked = item(3);
    fetchMock.mockResolvedValueOnce(json({}, { status: 500 }));
    await click(clicked);
    expect(clicked.isRead).toBe(false);
    expect(state.unreadCount).toBe(2);
  });

  it("stays read when it was already read in another tab", async () => {
    const clicked = item(3);
    fetchMock.mockResolvedValueOnce(
      json({ code: "not_found" }, { status: 404 }),
    );
    await click(clicked);
    expect(clicked.isRead).toBe(true);
    expect(state.unreadCount).toBe(1);
  });
});

describe("markAllRead", () => {
  it("marks everything at once", async () => {
    fetchMock.mockResolvedValueOnce(json({ marked: 2, unreadCount: 0 }));
    const done = chatActions.markAllRead();
    expect(readStates()).toEqual([true, true, true]);
    expect(state.unreadCount).toBe(0);
    await done;
    expect(fetchMock.mock.calls[0]?.[0]).toBe(`${REST_URL}activity/read-all`);
  });

  it("puts back only what was unread when saving fails", async () => {
    fetchMock.mockRejectedValueOnce(new TypeError("Failed to fetch"));
    await chatActions.markAllRead();
    expect(readStates()).toEqual([false, true, false]);
    expect(state.unreadCount).toBe(2);
    expect(panel.error).toBe("mark error");
  });
});
