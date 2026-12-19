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
  // The badges (header button, Launchpad tab) -------------------------------

  get hasUnread(): boolean {
    return this.unreadCount > 0;
  },

  /** "3", "99+", or "" when all is read. */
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

  get hasMoreItems(): boolean {
    return chatPanel()?.hasMore ?? false;
  },

  /** What happened, between the actor's name and the post's link. */
  get currentItemAction(): string {
    const { item } = getContext<Partial<ActivityContext>>();
    const { messages } = this.config;
    switch (item?.type) {
      case "comment_reply":
        return messages.commentReply;
      case "opportunity_pending":
        return messages.opportunityPending;
      case "opportunity_published":
        return messages.opportunityPublished;
      case "opportunity_returned_to_draft":
        return messages.opportunityReturnedToDraft;
      default:
        return messages.newComment;
    }
  },

  get currentItemTimeAgo(): string {
    const { item } = getContext<Partial<ActivityContext>>();
    if (!item?.createdAt) return "";
    return formatTimeAgo(item.createdAt, this.config.messages.timeAgo);
  },
} satisfies object & ThisType<ChatData>;
