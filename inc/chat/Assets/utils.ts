/**
 * Chat Store - Local Utilities
 *
 * File: inc/chat/Assets/utils.ts
 */
import { ApiError, isRecord } from "../../shared/Assets/store-utils.ts";
import type {
  ActivityResponse,
  TimeAgoMessages,
  UnreadResponse,
} from "./types.ts";

// The responses, checked before the store trusts them.

export const isUnreadResponse = (data: unknown): data is UnreadResponse =>
  isRecord(data) && typeof data.unreadCount === "number";

export const isActivityResponse = (data: unknown): data is ActivityResponse =>
  isRecord(data) &&
  Array.isArray(data.items) &&
  typeof data.page === "number" &&
  typeof data.hasMore === "boolean" &&
  isUnreadResponse(data);

/** The text to show for a failed call: the server's own (translated), or `fallback`. */
export function errorMessage(error: unknown, fallback: string): string {
  return (error instanceof ApiError && error.serverMessage) || fallback;
}

/** "3 min ago" for a MySQL datetime, which is read as the visitor's local time. */
export function formatTimeAgo(
  datetime: string,
  messages: TimeAgoMessages,
): string {
  const then = new Date(datetime.replace(" ", "T")).getTime();
  const minutes = Math.floor((Date.now() - then) / 60_000);
  if (minutes < 1) return messages.justNow;
  if (minutes < 60) return messages.minutes.replace("%d", String(minutes));

  const hours = Math.floor(minutes / 60);
  if (hours < 24) return messages.hours.replace("%d", String(hours));

  return messages.days.replace("%d", String(Math.floor(hours / 24)));
}
