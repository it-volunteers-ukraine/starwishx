/**
 * Chat Store - Local Utilities
 *
 * File: inc/chat/Assets/utils.ts
 */
import { ApiError, isRecord } from "../../shared/Assets/store-utils.ts";
import type { ActivityResponse, UnreadResponse } from "./types.ts";

// The responses, checked before the store trusts them.

export const isUnreadResponse = (data: unknown): data is UnreadResponse =>
  isRecord(data) && typeof data.unreadCount === "number";

export const isActivityResponse = (data: unknown): data is ActivityResponse =>
  isRecord(data) &&
  Array.isArray(data.items) &&
  typeof data.hasMore === "boolean" &&
  isUnreadResponse(data);

/** The text to show for a failed call: the server's own (translated), or `fallback`. */
export function errorMessage(error: unknown, fallback: string): string {
  return (error instanceof ApiError && error.serverMessage) || fallback;
}

/**
 * "3 min. ago" in the page's language, for an ISO 8601 datetime with its zone.
 * The browser knows the words and their plurals; `justNow` is ours.
 */
export function formatTimeAgo(datetime: string, justNow: string): string {
  const minutes = Math.floor((Date.now() - Date.parse(datetime)) / 60_000);
  if (minutes < 1) return justNow;

  const ago = new Intl.RelativeTimeFormat(
    document.documentElement.lang || undefined,
    { style: "short" },
  );
  if (minutes < 60) return ago.format(-minutes, "minute");

  const hours = Math.floor(minutes / 60);
  if (hours < 24) return ago.format(-hours, "hour");

  return ago.format(-Math.floor(hours / 24), "day");
}
