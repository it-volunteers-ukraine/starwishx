/**
 * The tour fetch helper (nonce contract, errors) and response guards.
 *
 * File: tests/ts/tour/utils.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { ApiError, isRecord } from "../../../inc/shared/Assets/store-utils.ts";
import type { TourState } from "../../../inc/tour/Assets/types.ts";
import {
  isScenariosResponse,
  isTourScenario,
  isTourStep,
  tourFetch,
} from "../../../inc/tour/Assets/utils.ts";
import { installTour, REST_URL, scenario, step } from "../support/tour.ts";

const fetchMock = vi.fn<typeof fetch>();
let state: TourState;

const json = (body: unknown, status = 200, headers = {}) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json", ...headers },
  });

const sentNonce = (index: number) =>
  new Headers(fetchMock.mock.calls[index]?.[1]?.headers).get("X-WP-Nonce");

beforeEach(() => {
  state = installTour();
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

describe("tourFetch", () => {
  it("sends the nonce and keeps the refreshed one", async () => {
    fetchMock.mockResolvedValueOnce(json({}, 200, { "X-WP-Nonce": "nonce-2" }));
    await tourFetch(`${REST_URL}complete`, isRecord, {
      method: "POST",
      body: { tourId: "launchpad-intro" },
    });
    expect(sentNonce(0)).toBe("nonce-1");
    expect(state.config.nonce).toBe("nonce-2");
    expect(fetchMock.mock.calls[0]?.[1]?.body).toBe(
      JSON.stringify({ tourId: "launchpad-intro" }),
    );
  });

  it("retries a stale nonce once, with the refreshed one", async () => {
    fetchMock
      .mockResolvedValueOnce(
        json({ code: "rest_cookie_invalid_nonce" }, 403, {
          "X-WP-Nonce": "nonce-2",
        }),
      )
      .mockResolvedValueOnce(json({ ok: true }));
    await expect(tourFetch(`${REST_URL}reset`, isRecord)).resolves.toEqual({
      ok: true,
    });
    expect(sentNonce(1)).toBe("nonce-2");
  });

  it("doesn't retry without a refreshed nonce", async () => {
    fetchMock.mockResolvedValueOnce(
      json({ code: "rest_cookie_invalid_nonce" }, 403),
    );
    await expect(
      tourFetch(`${REST_URL}reset`, isRecord),
    ).rejects.toBeInstanceOf(ApiError);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it("throws ApiError with the server's code and message", async () => {
    fetchMock.mockResolvedValueOnce(
      json({ code: "invalid_data", message: "Unknown tour." }, 422),
    );
    await expect(
      tourFetch(`${REST_URL}complete`, isRecord),
    ).rejects.toMatchObject({
      status: 422,
      code: "invalid_data",
      serverMessage: "Unknown tour.",
    });
  });

  it("rejects a success that isn't the expected JSON", async () => {
    fetchMock.mockResolvedValueOnce(new Response("<html>", { status: 200 }));
    await expect(
      tourFetch(`${REST_URL}scenarios`, isScenariosResponse),
    ).rejects.toThrow("Unexpected response");
  });
});

describe("guards", () => {
  it("accept what the server sends", () => {
    expect(isTourStep(step("a"))).toBe(true);
    expect(
      isTourStep(
        step("b", {
          attachTo: { element: ".x", on: "bottom" },
          panel: "profile",
          view: "profile",
          extraHighlights: [".y"],
        }),
      ),
    ).toBe(true);
    expect(isTourScenario(scenario("a"))).toBe(true);
    expect(isScenariosResponse({ scenarios: { a: scenario("a") } })).toBe(true);
  });

  it("accept PHP's empty array as no scenarios", () => {
    expect(isScenariosResponse({ scenarios: [] })).toBe(true);
  });

  it.each([
    ["null", null],
    ["no scenarios", {}],
    ["scenarios as a string", { scenarios: "none" }],
    [
      "a step without text",
      {
        scenarios: {
          a: scenario("a", { steps: [{ id: "s", title: "t" }] as never }),
        },
      },
    ],
    [
      "attachTo without an element",
      {
        scenarios: {
          a: scenario("a", { steps: [step("s", { attachTo: {} as never })] }),
        },
      },
    ],
    [
      "completed as a string",
      { scenarios: { a: { ...scenario("a"), completed: "yes" } } },
    ],
  ])("reject a scenarios response: %s", (_label, data) => {
    expect(isScenariosResponse(data)).toBe(false);
  });
});
