/**
 * nonceFetch(): the WP nonce contract shared by the comments and tour
 * stores (commentsFetch / tourFetch only pass their store's config).
 *
 * File: tests/ts/shared/nonce-fetch.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import {
  ApiError,
  isRecord,
  nonceFetch,
} from "../../../inc/shared/Assets/store-utils.ts";

const URL = "https://site.test/wp-json/test/v1/thing";
const fetchMock = vi.fn<typeof fetch>();
let config: { nonce: string };

const json = (body: unknown, status = 200, headers = {}) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json", ...headers },
  });

const sent = (index: number) => fetchMock.mock.calls[index]?.[1];
const sentNonce = (index: number) =>
  new Headers(sent(index)?.headers).get("X-WP-Nonce");

beforeEach(() => {
  config = { nonce: "nonce-1" };
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

describe("nonceFetch", () => {
  it("sends the nonce, the method and the JSON body", async () => {
    fetchMock.mockResolvedValueOnce(json({ ok: true }));
    await nonceFetch(config, URL, isRecord, {
      method: "POST",
      body: { tourId: "a" },
    });
    expect(sentNonce(0)).toBe("nonce-1");
    expect(sent(0)).toMatchObject({
      method: "POST",
      credentials: "same-origin",
      body: JSON.stringify({ tourId: "a" }),
    });
    expect(new Headers(sent(0)?.headers).get("Content-Type")).toBe(
      "application/json",
    );
  });

  it("sends a GET without a body or content type", async () => {
    fetchMock.mockResolvedValueOnce(json({}));
    await nonceFetch(config, URL, isRecord);
    expect(sent(0)).toMatchObject({ method: "GET", body: undefined });
    expect(new Headers(sent(0)?.headers).has("Content-Type")).toBe(false);
  });

  it("keeps the refreshed nonce in the config", async () => {
    fetchMock.mockResolvedValueOnce(json({}, 200, { "X-WP-Nonce": "nonce-2" }));
    await nonceFetch(config, URL, isRecord);
    expect(config.nonce).toBe("nonce-2");
  });

  it("retries a stale nonce once, with the refreshed one", async () => {
    fetchMock
      .mockResolvedValueOnce(
        json({ code: "rest_cookie_invalid_nonce" }, 403, {
          "X-WP-Nonce": "nonce-2",
        }),
      )
      .mockResolvedValueOnce(json({ ok: true }));
    await expect(
      nonceFetch(config, URL, isRecord, { method: "POST" }),
    ).resolves.toEqual({ ok: true });
    expect(sentNonce(1)).toBe("nonce-2");
    expect(sent(1)?.method).toBe("POST");
  });

  it("retries only once", async () => {
    const stale = () =>
      json({ code: "rest_cookie_invalid_nonce" }, 403, {
        "X-WP-Nonce": "nonce-2",
      });
    fetchMock.mockResolvedValueOnce(stale()).mockResolvedValueOnce(stale());
    await expect(nonceFetch(config, URL, isRecord)).rejects.toBeInstanceOf(
      ApiError,
    );
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it("doesn't retry without a refreshed nonce", async () => {
    fetchMock.mockResolvedValueOnce(
      json({ code: "rest_cookie_invalid_nonce" }, 403),
    );
    await expect(nonceFetch(config, URL, isRecord)).rejects.toBeInstanceOf(
      ApiError,
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it("throws ApiError with the server's code, message and field errors", async () => {
    fetchMock.mockResolvedValueOnce(
      json(
        {
          code: "invalid_data",
          message: "Unknown tour.",
          data: { field_errors: { tourId: "Unknown tour." } },
        },
        422,
      ),
    );
    await expect(nonceFetch(config, URL, isRecord)).rejects.toMatchObject({
      status: 422,
      code: "invalid_data",
      serverMessage: "Unknown tour.",
      fieldErrors: { tourId: "Unknown tour." },
    });
  });

  it("uses the status text when the error isn't JSON", async () => {
    fetchMock.mockResolvedValueOnce(
      new Response("<html>", { status: 502, statusText: "Bad Gateway" }),
    );
    await expect(nonceFetch(config, URL, isRecord)).rejects.toMatchObject({
      message: "502 Bad Gateway",
      code: "",
    });
  });

  it("rejects a success that isn't the expected JSON", async () => {
    fetchMock.mockResolvedValueOnce(new Response("<html>", { status: 200 }));
    await expect(nonceFetch(config, URL, isRecord)).rejects.toThrow(
      "Unexpected response",
    );
  });
});
