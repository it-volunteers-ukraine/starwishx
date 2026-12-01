/**
 * Tour Store — Utilities
 *
 * Fetching with the WP nonce contract, and the response guards. The nonce
 * lives in state.config (TourCore::getInitialState()).
 *
 * File: inc/tour/Assets/utils.ts
 */
import { ApiError, isRecord } from "../../shared/Assets/store-utils.ts";
import { tourStore } from "./stores.ts";
import type { ScenariosResponse, TourScenario, TourStep } from "./types.ts";

/** checkRestNonce() / core: the nonce doesn't match the session. */
const NONCE_INVALID = "rest_cookie_invalid_nonce";

interface FetchOptions {
  method?: "GET" | "POST";
  body?: Record<string, unknown>;
}

/**
 * Fetch helper for the tour REST calls, with the same nonce contract as
 * @wordpress/api-fetch's nonce middleware (and commentsFetch()).
 *
 * Every response's X-WP-Nonce replaces the stored nonce for later calls. A
 * 403 rest_cookie_invalid_nonce (the user logged in or out in another tab)
 * is retried once with the refreshed nonce, when the response carried one.
 *
 * The JSON is checked with `isValid`: a success without the expected body
 * (204, HTML from a proxy) throws. A failed response throws ApiError.
 */
export async function tourFetch<T>(
  url: string,
  isValid: (data: unknown) => data is T,
  options: FetchOptions = {},
  retryNonce?: string,
): Promise<T> {
  const { method = "GET", body } = options;
  const config = tourStore().state.config;

  const headers: Record<string, string> = {
    "X-WP-Nonce": retryNonce ?? config.nonce,
    "X-Requested-With": "XMLHttpRequest",
  };
  if (body) headers["Content-Type"] = "application/json";

  const response = await fetch(url, {
    method,
    credentials: "same-origin",
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });

  const refreshedNonce = response.headers.get("X-WP-Nonce");
  if (refreshedNonce && config.nonce !== refreshedNonce) {
    config.nonce = refreshedNonce;
  }

  if (!response.ok) {
    let errorBody: unknown = null;
    try {
      errorBody = await response.json();
    } catch {
      // Not JSON: the status text is the message.
    }
    const error = new ApiError(response.status, response.statusText, errorBody);
    if (
      retryNonce === undefined &&
      refreshedNonce &&
      response.status === 403 &&
      error.code === NONCE_INVALID
    ) {
      return tourFetch(url, isValid, options, refreshedNonce);
    }
    throw error;
  }

  let data: unknown = null;
  try {
    data = await response.json();
  } catch {
    // Not JSON: rejected by isValid below.
  }
  if (!isValid(data)) throw new Error(`Unexpected response from ${url}`);
  return data;
}

// --- Response guards ----------------------------------------------------

const isStringOrNull = (value: unknown): value is string | null =>
  value === null || typeof value === "string";

/** Enough of a step for the manager to build it: its id, texts and target. */
export const isTourStep = (data: unknown): data is TourStep =>
  isRecord(data) &&
  typeof data.id === "string" &&
  typeof data.title === "string" &&
  typeof data.text === "string" &&
  (data.attachTo === null ||
    (isRecord(data.attachTo) && typeof data.attachTo.element === "string")) &&
  isStringOrNull(data.panel) &&
  isStringOrNull(data.view);

export const isTourScenario = (data: unknown): data is TourScenario =>
  isRecord(data) &&
  typeof data.id === "string" &&
  typeof data.label === "string" &&
  Array.isArray(data.steps) &&
  data.steps.every(isTourStep) &&
  typeof data.completed === "boolean" &&
  typeof data.dismissed === "boolean";

/**
 * GET scenarios. PHP's empty array encodes as `[]`, not `{}`: a user with
 * no tours gets an array, which is read as no scenarios.
 */
export const isScenariosResponse = (data: unknown): data is ScenariosResponse =>
  isRecord(data) &&
  isRecord(data.scenarios) &&
  Object.values(data.scenarios).every(isTourScenario);
