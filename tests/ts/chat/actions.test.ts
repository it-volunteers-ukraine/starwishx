/**
 * The chat store: the badge and the feed's times, refresh and Load more,
 * marking as read - at once, undone when saving fails - and where focus goes
 * when the button that had it disappears.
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
  isRead: false,
  actorName: "Actor",
  actorAvatar: "",
  action: "left a review on",
  postTitle: "Post",
  postUrl: "https://site.test/post/",
  commentExcerpt: "",
  createdAt: "2026-12-19T12:00:00+00:00",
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
        justNow: "just now",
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

/** An element whose querySelector(All) and closest find what it is given. */
class Stub {
  readonly found: Record<string, Stub[]>;
  constructor(found: Record<string, Stub[]> = {}) {
    this.found = found;
  }
  querySelectorAll(selector: string): Stub[] {
    return this.found[selector] ?? [];
  }
  querySelector(selector: string): Stub | null {
    return this.querySelectorAll(selector)[0] ?? null;
  }
  closest(selector: string): Stub | null {
    return this.querySelector(selector);
  }
  focus(): void {
    page.activeElement = this;
  }
}

/** The document: its language, and the element with focus. */
let page: { documentElement: { lang: string }; activeElement: Stub | null };

/** getElement().ref for the next action. */
const setRef = (element: Stub) => {
  fake.ref = element as unknown as HTMLElement;
};

beforeEach(() => {
  state = makeState();
  panel = {
    _loaded: true,
    isLoading: false,
    isSaving: false,
    error: null,
    items: [item(3), item(2, { isRead: true }), item(1)],
    hasMore: true,
  };
  page = { documentElement: { lang: "en" }, activeElement: null };
  fake.ref = null;
  fake.stores.set("chat", state);
  fake.stores.set("launchpad", { panels: { chat: panel } });
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
  vi.stubGlobal("document", page);
  vi.stubGlobal("HTMLElement", Stub);
  vi.stubGlobal("requestAnimationFrame", (draw: () => void) => draw());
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
    expect(state.isEmpty).toBe(false);
    expect(state.hasMoreItems).toBe(true);
  });

  it("says it is empty once it is loaded", () => {
    panel.items = [];
    expect(state.isEmpty).toBe(true);
    expect(state.hasItems).toBe(false);
  });

  it("does nothing, and doesn't say it is empty, before it is loaded", async () => {
    fake.stores.set("launchpad", { panels: { chat: { _loaded: false } } });
    expect(state.panelItems).toEqual([]);
    expect(state.hasItems).toBe(false);
    expect(state.isEmpty).toBe(false);
    expect(state.hasMoreItems).toBe(false);

    await chatActions.refresh();
    await chatActions.loadMore();
    await chatActions.markAllRead();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it.each([
    ["en", "2026-12-19T12:00:30Z", "just now"],
    ["en", "2026-12-19T12:59:59Z", "59 min. ago"],
    ["en", "2026-12-19T13:00:00Z", "1 hr. ago"],
    ["en", "2026-12-20T11:59:59Z", "23 hr. ago"],
    ["en", "2026-12-20T12:00:00Z", "1 day ago"],
    ["en", "2026-12-22T12:00:00Z", "3 days ago"],
    ["uk", "2026-12-19T12:05:00Z", "5 хв тому"],
    ["uk", "2026-12-20T12:00:00Z", "1 дн. тому"],
  ])("says how long ago, in %s, at %s", (lang, now, text) => {
    page.documentElement.lang = lang;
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
    expect(panel.hasMore).toBe(false);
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
  const more = { items: [item(0)], hasMore: false, unreadCount: 4 };

  it("adds what comes after the last one", async () => {
    fetchMock.mockResolvedValueOnce(json(more));
    const done = chatActions.loadMore();
    expect(state.isLoadingMore).toBe(true);
    // A second click while it runs sends nothing.
    await chatActions.loadMore();
    await done;

    expect(fetchMock).toHaveBeenCalledExactlyOnceWith(
      `${REST_URL}activity?before=1`,
      expect.objectContaining({ method: "GET" }),
    );
    expect(ids()).toEqual([3, 2, 1, 0]);
    expect(panel.hasMore).toBe(false);
    expect(state.unreadCount).toBe(4);
    expect(state.isLoadingMore).toBe(false);
  });

  it("adds nothing to a feed refreshed meanwhile", async () => {
    fetchMock.mockResolvedValueOnce(json(more));
    const done = chatActions.loadMore();
    panel.items = [item(5), item(4)];
    await done;

    expect(ids()).toEqual([5, 4]);
    expect(panel.hasMore).toBe(true);
    expect(state.isLoadingMore).toBe(false);
  });

  it("keeps the feed when it fails", async () => {
    fetchMock.mockResolvedValueOnce(new Response("<html></html>"));
    await chatActions.loadMore();
    expect(ids()).toEqual([3, 2, 1]);
    expect(panel).toMatchObject({ hasMore: true, error: "load error" });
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
    expect(panel.error).toBe("mark error");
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

describe("focus", () => {
  const link = new Stub();
  const added = new Stub();
  const heading = new Stub();
  const elsewhere = new Stub();
  const launchpadPanel = new Stub({
    ".panel-title": [heading],
    ".activity-item__text a": [link, link, link, added],
  });
  const button = new Stub({ ".launchpad-panel": [launchpadPanel] });
  const row = new Stub({
    ".activity-item__read": [button],
    ".activity-item__text a": [link],
  });

  const cases = [
    {
      name: "Mark as read: to the title",
      ref: row,
      run: () => {
        fake.context = { item: item(3) };
        return chatActions.markItemRead();
      },
      target: link,
    },
    {
      name: "Mark all read: to the heading",
      ref: button,
      run: () => chatActions.markAllRead(),
      target: heading,
    },
    {
      name: "Load more: to the first one added",
      ref: button,
      run: () => chatActions.loadMore(),
      target: added,
    },
  ];

  beforeEach(() => {
    fetchMock.mockResolvedValueOnce(
      json({ items: [item(0)], hasMore: false, unreadCount: 0 }),
    );
  });

  it.each(cases)("moves from $name", async ({ ref, run, target }) => {
    setRef(ref);
    page.activeElement = button;
    await run();
    expect(page.activeElement).toBe(target);
  });

  it.each(cases)("stays elsewhere: $name", async ({ ref, run }) => {
    setRef(ref);
    page.activeElement = elsewhere;
    await run();
    expect(page.activeElement).toBe(elsewhere);
  });

  it("goes to the heading when Load more added nothing", async () => {
    fetchMock.mockReset();
    fetchMock.mockResolvedValueOnce(
      json({ items: [], hasMore: false, unreadCount: 0 }),
    );
    panel.items = [item(3), item(2), item(1), item(0)];
    setRef(button);
    page.activeElement = button;
    await chatActions.loadMore();
    expect(page.activeElement).toBe(heading);
  });
});
