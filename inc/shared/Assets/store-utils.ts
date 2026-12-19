/**
 * Shared Store Utilities (TypeScript)
 *
 * Helpers every Interactivity API store needs, written once: getter mixing,
 * history entries the core runtime accepts, and narrowing. Imported by the
 * TypeScript stores and bundled into each.
 *
 * File: inc/shared/Assets/store-utils.ts
 */
import type { withSyncEvent } from "@wordpress/interactivity";

/**
 * What withSyncEvent() returns: an action that may use the event
 * synchronously (preventDefault, currentTarget). Its parameter type is
 * `Function`, so the wrapped callback's own signature is not kept.
 */
export type SyncAwareAction = ReturnType<typeof withSyncEvent>;

// --- Narrowing ----------------------------------------------------------

/** A non-null object whose properties can be read as unknown. */
export function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null;
}

/**
 * Is `key` one of `keys`? Narrows a string from the DOM (a data-field, an
 * input's value) to the keys an action may write.
 */
export function isKeyOf<const K extends string>(
  keys: readonly K[],
  key: string | undefined,
): key is K {
  return keys.some((known) => known === key);
}

/**
 * Which fields have an error: `{ title: "Required", url: null }` gives
 * `{ title: true, url: false }`. For aria-invalid, which data-wp-bind must
 * get as a boolean - a message would be written out as the attribute's value
 * (Shared\View\FieldError).
 */
export function invalidFields<K extends string>(
  errors: Readonly<Record<K, string | null>>,
): Record<K, boolean> {
  // Object.entries() and fromEntries() widen the keys to string.
  return Object.fromEntries(
    Object.entries(errors).map(([field, message]) => [field, !!message]),
  ) as Record<K, boolean>;
}

/** A fetch cancelled through its AbortController. */
export function isAbortError(error: unknown): boolean {
  return error instanceof DOMException && error.name === "AbortError";
}

// --- Fetching ---------------------------------------------------------

/**
 * A failed response: its HTTP status, the WP error `code`, the server's own
 * (translated) `serverMessage` and its `fieldErrors` (`data.field_errors`,
 * see AbstractApiController). Thrown by the stores' fetch helpers.
 */
export class ApiError extends Error {
  override readonly name = "ApiError";
  readonly status: number;
  readonly code: string;
  readonly serverMessage: string;
  readonly fieldErrors: Record<string, string> | null;

  constructor(status: number, statusText: string, body: unknown) {
    super(`${status} ${statusText}`);
    const error = isRecord(body) ? body : {};
    const data = isRecord(error.data) ? error.data : {};
    this.status = status;
    this.code = typeof error.code === "string" ? error.code : "";
    this.serverMessage = typeof error.message === "string" ? error.message : "";
    this.fieldErrors = isRecord(data.field_errors)
      ? Object.fromEntries(
          Object.entries(data.field_errors).filter(
            (entry): entry is [string, string] => typeof entry[1] === "string",
          ),
        )
      : null;
  }
}

/** checkRestNonce() / core: the nonce doesn't match the session. */
const NONCE_INVALID = "rest_cookie_invalid_nonce";

export interface NonceFetchOptions {
  method?: "GET" | "POST" | "PUT" | "DELETE";
  body?: Record<string, unknown>;
}

/**
 * Fetch from the site's REST API with the WP nonce, under the same contract
 * as @wordpress/api-fetch's nonce middleware. `config` is the store's
 * hydrated config holding the nonce (a reactive object, so the store sees
 * the refreshed one).
 *
 * Every response's X-WP-Nonce replaces `config.nonce` for later calls. A
 * 403 rest_cookie_invalid_nonce (the user logged in or out in another tab)
 * is retried once with the refreshed nonce, when the response carried one.
 *
 * The JSON is checked with `isValid`: a success without the expected body
 * (204, HTML from a proxy) throws. A failed response throws ApiError.
 *
 * The comments, tour, favorites and chat stores use it as is; the Gateway and Launchpad keep
 * their own (aborts, login-state handling).
 */
export async function nonceFetch<T>(
  config: { nonce: string },
  url: string,
  isValid: (data: unknown) => data is T,
  options: NonceFetchOptions = {},
  retryNonce?: string,
): Promise<T> {
  const { method = "GET", body } = options;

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
      return nonceFetch(config, url, isValid, options, refreshedNonce);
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

// --- State --------------------------------------------------------------

/** `A | B | C` -> `A & B & C`. */
type UnionToIntersection<U> = (
  U extends unknown ? (union: U) => void : never
) extends (intersection: infer I) => void
  ? I
  : never;

/**
 * Mixes the sources' properties into the target, copying getters and setters
 * as accessors instead of evaluating them - so a getter's `this` stays the
 * reactive state. Returns the target, typed as all of them.
 */
export function extendState<T extends object, S extends object[]>(
  target: T,
  ...sources: S
): T & UnionToIntersection<S[number]>;
export function extendState(target: object, ...sources: object[]): object {
  for (const source of sources) {
    Object.defineProperties(target, Object.getOwnPropertyDescriptors(source));
  }
  return target;
}

// --- History ------------------------------------------------------------

/**
 * history.state for a new or rewritten entry: `extra` next to what the
 * current entry already holds. Core's Interactivity API runtime stamps the
 * page's entry with `wpInteractivityId` and reloads the page on Back/Forward
 * to any non-null entry without it (it takes it for another session's), so
 * an entry written as just `{ panel }` or `{}` makes every Back a full page
 * load.
 */
export function historyState<T extends object>(
  extra: T,
): Record<string, unknown> & T {
  const current: unknown = window.history.state;
  return { ...(isRecord(current) ? current : {}), ...extra };
}
