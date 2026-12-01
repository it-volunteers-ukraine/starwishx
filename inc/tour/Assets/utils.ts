/**
 * Tour Store — Utilities
 *
 * Fetching with the WP nonce contract, and the response guards. The nonce
 * lives in state.config (TourCore::getInitialState()).
 *
 * File: inc/tour/Assets/utils.ts
 */
import {
  isRecord,
  nonceFetch,
  type NonceFetchOptions,
} from "../../shared/Assets/store-utils.ts";
import { tourStore } from "./stores.ts";
import type { ScenariosResponse, TourScenario, TourStep } from "./types.ts";

/**
 * Fetch helper for the tour REST calls: nonceFetch() (the WP nonce
 * contract, a 403 stale-nonce retry, ApiError, a JSON guard) with the tour
 * store's config, where the nonce lives.
 */
export function tourFetch<T>(
  url: string,
  isValid: (data: unknown) => data is T,
  options?: NonceFetchOptions,
): Promise<T> {
  return nonceFetch(tourStore().state.config, url, isValid, options);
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
    (isRecord(data.attachTo) &&
      typeof data.attachTo.element === "string" &&
      typeof data.attachTo.on === "string")) &&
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
