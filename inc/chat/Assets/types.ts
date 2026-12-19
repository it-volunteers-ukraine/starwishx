/**
 * Chat Store - Types
 *
 * The PHP side of each type is named on it.
 *
 * File: inc/chat/Assets/types.ts
 */
import type { chatActions } from "./chat/actions.ts";
import type { chatGetters } from "./chat/getters.ts";

/** One notification - ActivityService::formatItem(). */
export interface ActivityItem {
  id: number;
  /** "new_comment", "comment_reply", "opportunity_pending"... (NotificationService). */
  type: string;
  isRead: boolean;
  actorName: string;
  actorAvatar: string;
  postTitle: string;
  postUrl: string;
  commentExcerpt: string;
  rating: number;
  /** MySQL datetime ("2026-12-19 13:00:53") in the site's timezone. */
  createdAt: string;
}

/** A page of the feed, and the chat panel's state - ActivityService::getActivity(). */
export interface ActivityFeed {
  items: ActivityItem[];
  total: number;
  page: number;
  totalPages: number;
  hasMore: boolean;
}

/** POST activity/{id}/read and activity/read-all - ActivityController. */
export interface UnreadResponse {
  unreadCount: number;
}

/** GET activity - ActivityController::getActivity(). */
export type ActivityResponse = ActivityFeed & UnreadResponse;

/** Translated, with %d for the number. */
export interface TimeAgoMessages {
  justNow: string;
  minutes: string;
  hours: string;
  days: string;
}

/** Hydrated by ChatCore::enqueueAssets(); the client declares none of it. */
export interface ChatServerState {
  unreadCount: number;
  config: {
    nonce: string;
    restUrl: string;
    messages: {
      loadError: string;
      markError: string;
      newComment: string;
      commentReply: string;
      opportunityPending: string;
      opportunityPublished: string;
      opportunityReturnedToDraft: string;
      noActivity: string;
      timeAgo: TimeAgoMessages;
    };
  };
}

export interface ChatClientState {
  isRefreshing: boolean;
  isLoadingMore: boolean;
}

export type ChatData = ChatServerState & ChatClientState;

/** The context of a row in the feed: data-wp-each--item (ChatPanel.php). */
export interface ActivityContext {
  item: ActivityItem;
}

export interface ChatStore {
  state: ChatData & typeof chatGetters;
  actions: typeof chatActions;
}
