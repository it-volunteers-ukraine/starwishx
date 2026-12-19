/**
 * Chat Store - Getters
 *
 * Mixed into the client state with extendState(), so `this` is the reactive
 * state.
 *
 * File: inc/chat/Assets/chat/getters.ts
 */
import { getContext } from "@wordpress/interactivity";
import { chatPanel } from "../stores.ts";
import type { ActivityContext, ActivityItem, ChatData } from "../types.ts";
import { formatTimeAgo } from "../utils.ts";

export const chatGetters = {
  // The badge on the Launchpad tab --------------------------------------------

  get hasUnread(): boolean {
    return this.unreadCount > 0;
  },

  /** "3", "99+", or "" when all is read - as ChatCore::unreadBadge(). */
  get badgeText(): string {
    if (this.unreadCount > 99) return "99+";
    return this.unreadCount > 0 ? String(this.unreadCount) : "";
  },

  // The feed ----------------------------------------------------------------

  get panelItems(): ActivityItem[] {
    return chatPanel()?.items ?? [];
  },

  get hasItems(): boolean {
    return (chatPanel()?.items.length ?? 0) > 0;
  },

  /** Loaded, and nothing there. Not the opposite of hasItems: it may still load. */
  get isEmpty(): boolean {
    return chatPanel()?.items.length === 0;
  },

  get hasMoreItems(): boolean {
    return chatPanel()?.hasMore ?? false;
  },

  get currentItemTimeAgo(): string {
    const { item } = getContext<Partial<ActivityContext>>();
    if (!item?.createdAt) return "";
    return formatTimeAgo(item.createdAt, this.config.messages.justNow);
  },
} satisfies object & ThisType<ChatData>;
