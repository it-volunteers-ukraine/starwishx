/**
 * Comments Store — Utilities
 *
 * Fetching with the WP nonce contract, the response guards and the error
 * text. The nonce lives in state.config (CommentsCore::getConfig()).
 *
 * File: inc/comments/Assets/utils.ts
 */
import {
  ApiError,
  isRecord,
  nonceFetch,
  type NonceFetchOptions,
} from "../../shared/Assets/store-utils.ts";
import { commentsStore } from "./stores.ts";
import type {
  Aggregates,
  CommentListResponse,
  CommentNode,
  CommentWriteResponse,
} from "./types.ts";

/**
 * Fetch helper for the comments REST calls: nonceFetch() (the WP nonce
 * contract, a 403 stale-nonce retry, ApiError, a JSON guard) with the
 * comments store's config, where the nonce lives.
 */
export function commentsFetch<T>(
  url: string,
  isValid: (data: unknown) => data is T,
  options?: NonceFetchOptions,
): Promise<T> {
  return nonceFetch(commentsStore().state.config, url, isValid, options);
}

/**
 * The text to show for a failed call. The comments forms have no per-field
 * slots, so a field error comes first (say, the comment is too long: its
 * 422's own message is only "Please correct the highlighted fields."), then
 * the server's message, else `fallback`.
 */
export function errorMessage(error: unknown, fallback: string): string {
  if (!(error instanceof ApiError)) return fallback;
  const [fieldError] = Object.values(error.fieldErrors ?? {});
  return fieldError || error.serverMessage || fallback;
}

// --- Response guards ----------------------------------------------------

const isAggregates = (data: unknown): data is Aggregates =>
  isRecord(data) &&
  typeof data.count === "number" &&
  typeof data.avg === "number";

/**
 * Enough of a CommentNode for the list to render it: the id the loops key
 * on, the text fields and the replies array. The flags only hide controls.
 */
export const isCommentNode = (data: unknown): data is CommentNode =>
  isRecord(data) &&
  typeof data.id === "number" &&
  typeof data.author === "string" &&
  typeof data.content === "string" &&
  typeof data.date === "string" &&
  (data.rating === null || typeof data.rating === "number") &&
  Array.isArray(data.replies);

export const isListResponse = (data: unknown): data is CommentListResponse =>
  isRecord(data) &&
  Array.isArray(data.items) &&
  data.items.every(isCommentNode) &&
  typeof data.total_pages === "number";

export const isWriteResponse = (data: unknown): data is CommentWriteResponse =>
  isRecord(data) &&
  isCommentNode(data.comment) &&
  isAggregates(data.aggregates);
