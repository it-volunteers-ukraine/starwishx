/**
 * The tour fetch helper (nonceFetch with the tour store's config) and the
 * response guards. The nonce contract itself: shared/nonce-fetch.test.ts.
 *
 * File: tests/ts/tour/utils.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { isRecord } from "../../../inc/shared/Assets/store-utils.ts";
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

beforeEach(() => {
  state = installTour();
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

describe("tourFetch", () => {
  it("uses and refreshes the tour store's nonce", async () => {
    fetchMock.mockResolvedValueOnce(
      new Response("{}", {
        headers: {
          "Content-Type": "application/json",
          "X-WP-Nonce": "nonce-2",
        },
      }),
    );
    await tourFetch(`${REST_URL}complete`, isRecord, { method: "POST" });
    expect(
      new Headers(fetchMock.mock.calls[0]?.[1]?.headers).get("X-WP-Nonce"),
    ).toBe("nonce-1");
    expect(state.config.nonce).toBe("nonce-2");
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
          a: { ...scenario("a"), steps: [{ id: "s", title: "t" }] },
        },
      },
    ],
    [
      "attachTo without an element",
      {
        scenarios: {
          a: {
            ...scenario("a"),
            steps: [{ ...step("s"), attachTo: { on: "top" } }],
          },
        },
      },
    ],
    [
      "attachTo without a placement",
      {
        scenarios: {
          a: {
            ...scenario("a"),
            steps: [{ ...step("s"), attachTo: { element: ".x" } }],
          },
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
