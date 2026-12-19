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
  isRead: boolean;
  /** Empty when the recipient isn't told who it was (an editor). */
  actorName: string;
  actorAvatar: string;
  /** What happened, translated: "replied to your review on". */
  action: string;
  postTitle: string;
  postUrl: string;
  commentExcerpt: string;
  /** ISO 8601 with its zone: "2026-12-19T11:00:53+00:00". */
  createdAt: string;
}

/** The chat panel's state, and a part of the feed - ActivityService::getActivity(). */
export interface ActivityFeed {
  /** Newest first. */
  items: ActivityItem[];
  /** Are there older ones? */
  hasMore: boolean;
}

/** POST activity/{id}/read and activity/read-all - ActivityController. */
export interface UnreadResponse {
  unreadCount: number;
}

/** GET activity - ActivityController::getActivity(). */
export type ActivityResponse = ActivityFeed & UnreadResponse;

/** Hydrated by ChatCore::enqueueAssets(); the client declares none of it. */
export interface ChatServerState {
  unreadCount: number;
  config: {
    nonce: string;
    restUrl: string;
    messages: {
      loadError: string;
      markError: string;
      justNow: string;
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
