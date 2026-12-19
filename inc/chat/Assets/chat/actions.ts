/**
 * Chat Store - Actions
 *
 * File: inc/chat/Assets/chat/actions.ts
 */
import { getContext } from "@wordpress/interactivity";
import { ApiError, nonceFetch } from "../../../shared/Assets/store-utils.ts";
import { chatPanel, chatStore } from "../stores.ts";
import type { ActivityContext } from "../types.ts";
import {
  errorMessage,
  isActivityResponse,
  isUnreadResponse,
} from "../utils.ts";

/** How long an error stays. */
const ERROR_MS = 5000;

let errorTimer: ReturnType<typeof setTimeout> | undefined;

/** Shows an error above the feed; a newer one restarts the time. */
function flashError(panel: { error: string | null }, message: string): void {
  clearTimeout(errorTimer);
  panel.error = message;
  errorTimer = setTimeout(() => {
    panel.error = null;
  }, ERROR_MS);
}

export const chatActions = {
  /** Loads the feed afresh, from its first page. */
  async refresh(): Promise<void> {
    const { state } = chatStore();
    const panel = chatPanel();
    if (!panel || state.isRefreshing) return;

    const { config } = state;
    state.isRefreshing = true;
    try {
      const { unreadCount, ...feed } = await nonceFetch(
        config,
        `${config.restUrl}activity`,
        isActivityResponse,
      );
      Object.assign(panel, feed);
      state.unreadCount = unreadCount;
    } catch (error) {
      flashError(panel, errorMessage(error, config.messages.loadError));
    } finally {
      state.isRefreshing = false;
    }
  },

  /** Adds the next page to the feed. */
  async loadMore(): Promise<void> {
    const { state } = chatStore();
    const panel = chatPanel();
    if (!panel || state.isLoadingMore) return;

    const { config } = state;
    state.isLoadingMore = true;
    try {
      const data = await nonceFetch(
        config,
        `${config.restUrl}activity?page=${panel.page + 1}`,
        isActivityResponse,
      );
      // Notifications that came in meanwhile push the pages down, so this
      // one can start with items the feed already has.
      const known = new Set(panel.items.map(({ id }) => id));
      panel.items = [
        ...panel.items,
        ...data.items.filter(({ id }) => !known.has(id)),
      ];
      panel.page = data.page;
      panel.hasMore = data.hasMore;
      state.unreadCount = data.unreadCount;
    } catch (error) {
      flashError(panel, errorMessage(error, config.messages.loadError));
    } finally {
      state.isLoadingMore = false;
    }
  },

  /** Marks the clicked notification as read: at once, undone if saving fails. */
  async markItemRead(): Promise<void> {
    // Read before the await: the element's scope is gone after it.
    const { item } = getContext<ActivityContext>();
    if (item.isRead) return;

    const { state } = chatStore();
    const { config } = state;
    item.isRead = true;
    state.unreadCount = Math.max(0, state.unreadCount - 1);

    try {
      const { unreadCount } = await nonceFetch(
        config,
        `${config.restUrl}activity/${item.id}/read`,
        isUnreadResponse,
        { method: "POST" },
      );
      state.unreadCount = unreadCount;
    } catch (error) {
      // 404: already read (in another tab) or deleted. Nothing to undo.
      if (error instanceof ApiError && error.status === 404) return;
      item.isRead = false;
      state.unreadCount += 1;
    }
  },

  /** Marks everything as read: at once, undone if saving fails. */
  async markAllRead(): Promise<void> {
    const { state } = chatStore();
    const panel = chatPanel();
    if (!panel) return;

    const { config, unreadCount } = state;
    const unread = panel.items.filter((item) => !item.isRead);
    for (const item of unread) item.isRead = true;
    state.unreadCount = 0;

    try {
      await nonceFetch(
        config,
        `${config.restUrl}activity/read-all`,
        isUnreadResponse,
        { method: "POST" },
      );
    } catch (error) {
      for (const item of unread) item.isRead = false;
      state.unreadCount = unreadCount;
      flashError(panel, errorMessage(error, config.messages.markError));
    }
  },
};
