/**
 * The tour store's actions: which tour starts, the server record of
 * finished tours (sent in order), and refreshing the tours after a role
 * change. TourManager is mocked: Shepherd never loads.
 *
 * File: tests/ts/tour/actions.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { launch, tourActions } from "../../../inc/tour/Assets/tour/actions.ts";
import type {
  TourScenario,
  TourState,
} from "../../../inc/tour/Assets/types.ts";
import { fake } from "../support/interactivity.ts";
import { installTour, REST_URL, scenario, step } from "../support/tour.ts";

const manager = vi.hoisted(() => ({
  start: vi.fn<(scenario: TourScenario) => void>(),
}));

vi.mock("../../../inc/tour/Assets/tour/manager.ts", () => ({
  TourManager: class {
    start = manager.start;
  },
}));

const fetchMock = vi.fn<typeof fetch>();
let state: TourState;

const ok = (body: unknown = {}) =>
  new Response(JSON.stringify(body), {
    headers: { "Content-Type": "application/json" },
  });

/** The URL fetch() was called with (the store passes strings). */
const urlOf = (input: string | URL | Request): string =>
  typeof input === "string"
    ? input
    : input instanceof URL
      ? input.href
      : input.url;

/** The REST calls made, as "METHOD endpoint {tourId}". */
const calls = () =>
  fetchMock.mock.calls.map(([url, init]) => {
    const endpoint = urlOf(url).replace(REST_URL, "");
    const body = typeof init?.body === "string" ? ` ${init.body}` : "";
    return `${init?.method ?? "GET"} ${endpoint}${body}`;
  });

/** Click a trigger button with this data-tour-id. */
function clicked(tourId: string): void {
  const element = new HTMLElement();
  element.dataset.tourId = tourId;
  fake.ref = element;
}

beforeEach(() => {
  state = installTour({
    "launchpad-intro": scenario("launchpad-intro"),
    "opportunity-form": scenario("opportunity-form"),
  });
  manager.start.mockReset();
  fetchMock.mockReset();
  fetchMock.mockImplementation(async () => ok());
  vi.stubGlobal("fetch", fetchMock);
});

describe("starting a tour", () => {
  it("starts the tour the trigger names", () => {
    clicked("opportunity-form");
    tourActions.startTour();
    expect(state.activeTour).toBe("opportunity-form");
    expect(manager.start).toHaveBeenCalledWith(
      state.scenarios["opportunity-form"],
    );
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("ignores a trigger for an unknown tour", () => {
    clicked("nope");
    tourActions.startTour();
    expect(state.activeTour).toBeNull();
    expect(manager.start).not.toHaveBeenCalled();
  });

  it("doesn't start a second tour while one runs", () => {
    launch(state.scenarios["launchpad-intro"]!);
    launch(state.scenarios["opportunity-form"]!);
    expect(state.activeTour).toBe("launchpad-intro");
    expect(manager.start).toHaveBeenCalledTimes(1);
  });

  it("doesn't start a tour without steps", () => {
    launch(scenario("empty", { steps: [] }));
    expect(state.activeTour).toBeNull();
    expect(manager.start).not.toHaveBeenCalled();
  });

  it("resets a finished tour before retaking it", async () => {
    const intro = state.scenarios["launchpad-intro"]!;
    intro.completed = true;
    intro.dismissed = true;
    launch(intro);
    expect(intro).toMatchObject({ completed: false, dismissed: false });
    await vi.waitFor(() =>
      expect(calls()).toEqual(['POST reset {"tourId":"launchpad-intro"}']),
    );
  });

  it("the sidebar trigger prefers a tour not yet finished", () => {
    state.scenarios["launchpad-intro"]!.completed = true;
    tourActions.startFirstAvailable();
    expect(state.activeTour).toBe("opportunity-form");
  });

  it("the sidebar trigger retakes the first tour once all are finished", () => {
    state.scenarios["launchpad-intro"]!.completed = true;
    state.scenarios["opportunity-form"]!.dismissed = true;
    tourActions.startFirstAvailable();
    expect(state.activeTour).toBe("launchpad-intro");
  });
});

describe("finishing a tour", () => {
  it("records a completed tour", async () => {
    launch(state.scenarios["launchpad-intro"]!);
    tourActions.completeTour();
    expect(state.activeTour).toBeNull();
    expect(state.scenarios["launchpad-intro"]!.completed).toBe(true);
    await vi.waitFor(() =>
      expect(calls()).toEqual(['POST complete {"tourId":"launchpad-intro"}']),
    );
  });

  it("records a dismissed tour", async () => {
    launch(state.scenarios["launchpad-intro"]!);
    tourActions.dismissTour();
    expect(state.scenarios["launchpad-intro"]!.dismissed).toBe(true);
    await vi.waitFor(() =>
      expect(calls()).toEqual(['POST dismiss {"tourId":"launchpad-intro"}']),
    );
  });

  it("ignores a finish with no tour running", () => {
    tourActions.completeTour();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("sends a retake's reset before the dismiss of a quick Skip", async () => {
    // The reset answers slowly; the dismiss must wait for it.
    const slowReset = Promise.withResolvers<Response>();
    fetchMock.mockImplementationOnce(() => slowReset.promise);

    const intro = state.scenarios["launchpad-intro"]!;
    intro.completed = true;
    launch(intro);
    tourActions.dismissTour();

    await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    slowReset.resolve(ok());
    await vi.waitFor(() =>
      expect(calls()).toEqual([
        'POST reset {"tourId":"launchpad-intro"}',
        'POST dismiss {"tourId":"launchpad-intro"}',
      ]),
    );
  });

  it("keeps sending after a failed write", async () => {
    fetchMock.mockImplementationOnce(async () => {
      throw new TypeError("offline");
    });
    const intro = state.scenarios["launchpad-intro"]!;
    intro.dismissed = true;
    launch(intro);
    tourActions.completeTour();
    await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
    expect(calls()[1]).toBe('POST complete {"tourId":"launchpad-intro"}');
  });
});

describe("refreshing the tours", () => {
  const contributorTours = {
    scenarios: {
      "opportunity-form": scenario("opportunity-form", { steps: [step("a")] }),
    },
  };

  it("replaces the tours with the server's", async () => {
    fetchMock.mockImplementationOnce(async () => ok(contributorTours));
    await tourActions.refreshScenarios();
    expect(calls()).toEqual(["GET scenarios"]);
    expect(Object.keys(state.scenarios)).toEqual(["opportunity-form"]);
  });

  it("keeps the tours when the answer isn't valid", async () => {
    fetchMock.mockImplementationOnce(async () => ok({ scenarios: "none" }));
    await tourActions.refreshScenarios();
    expect(Object.keys(state.scenarios)).toEqual([
      "launchpad-intro",
      "opportunity-form",
    ]);
  });

  it("waits for a running tour to end, then refreshes", async () => {
    launch(state.scenarios["launchpad-intro"]!);
    await tourActions.refreshScenarios();
    expect(fetchMock).not.toHaveBeenCalled();

    fetchMock.mockImplementation(async (url) =>
      urlOf(url).endsWith("scenarios") ? ok(contributorTours) : ok(),
    );
    tourActions.completeTour();
    await vi.waitFor(() =>
      expect(Object.keys(state.scenarios)).toEqual(["opportunity-form"]),
    );
    // After the completion was recorded, so the answer includes it.
    expect(calls()).toEqual([
      'POST complete {"tourId":"launchpad-intro"}',
      "GET scenarios",
    ]);
  });
});
