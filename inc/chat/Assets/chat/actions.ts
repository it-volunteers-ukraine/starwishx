/**
 * Chat Store - Actions
 *
 * File: inc/chat/Assets/chat/actions.ts
 */
import { getContext, getElement } from "@wordpress/interactivity";
import { ApiError, nonceFetch } from "../../../shared/Assets/store-utils.ts";
import { chatPanel, chatStore } from "../stores.ts";
import type { ActivityContext } from "../types.ts";
import {
  errorMessage,
  isActivityResponse,
  isUnreadResponse,
} from "../utils.ts";
import { focusAddedItem, focusHeading, focusItemLink } from "./focus.ts";

/** How long an error stays. */
const ERROR_MS = 5000;

let errorTimer: ReturnType<typeof setTimeout> | undefined;

/** Shows an error above the feed; a newer one restarts the time. */
function flashError(message: string): void {
  const panel = chatPanel();
  if (!panel) return;

  clearTimeout(errorTimer);
  panel.error = message;
  errorTimer = setTimeout(() => {
    panel.error = null;
  }, ERROR_MS);
}

export const chatActions = {
  /** Loads the feed afresh, from the newest notification. */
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
      flashError(errorMessage(error, config.messages.loadError));
    } finally {
      state.isRefreshing = false;
    }
  },

  /** Adds the notifications that come after the last one in the feed. */
  async loadMore(): Promise<void> {
    const { state } = chatStore();
    const panel = chatPanel();
    const last = panel?.items.at(-1);
    if (!panel || !last || state.isLoadingMore) return;

    // Read before the await: the element's scope is gone after it.
    const { ref } = getElement();
    const { config } = state;
    state.isLoadingMore = true;
    try {
      const data = await nonceFetch(
        config,
        `${config.restUrl}activity?before=${last.id}`,
        isActivityResponse,
      );
      // Refreshed meanwhile: these no longer follow what the feed shows.
      if (panel.items.at(-1)?.id !== last.id) return;

      focusAddedItem(ref, panel.items.length);
      panel.items = [...panel.items, ...data.items];
      panel.hasMore = data.hasMore;
      state.unreadCount = data.unreadCount;
    } catch (error) {
      flashError(errorMessage(error, config.messages.loadError));
    } finally {
      state.isLoadingMore = false;
    }
  },

  /** Marks the clicked notification as read: at once, undone if saving fails. */
  async markItemRead(): Promise<void> {
    // Read before the await, as above.
    const { item } = getContext<ActivityContext>();
    if (item.isRead) return;

    const { state } = chatStore();
    const { config } = state;
    focusItemLink(getElement().ref);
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
      flashError(errorMessage(error, config.messages.markError));
    }
  },

  /** Marks everything as read: at once, undone if saving fails. */
  async markAllRead(): Promise<void> {
    const { state } = chatStore();
    const panel = chatPanel();
    if (!panel) return;

    const { config, unreadCount } = state;
    const unread = panel.items.filter((item) => !item.isRead);
    focusHeading(getElement().ref);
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
      flashError(errorMessage(error, config.messages.markError));
    }
  },
};
