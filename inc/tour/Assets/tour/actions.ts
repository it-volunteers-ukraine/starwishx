/**
 * Tour Store — Actions
 *
 * Starting a tour, and keeping the server's record (completed / dismissed)
 * in step. Every way in (a trigger button, the sidebar trigger, the
 * first-visit auto-start) goes through launch(); Shepherd itself is driven
 * by TourManager.
 *
 * The REST writes are fire-and-forget, the client state is already right,
 * and a failed write only means the tour may show again next visit. They
 * are chained, so they reach the server in the order they were made: a
 * retake's `reset` can't land after the `dismiss` of a quick Skip and
 * erase it.
 *
 * File: inc/tour/Assets/tour/actions.ts
 */
import { getElement } from "@wordpress/interactivity";
import { isRecord } from "../../../shared/Assets/store-utils.ts";
import { tourStore } from "../stores.ts";
import type { TourScenario } from "../types.ts";
import { isScenariosResponse, tourFetch } from "../utils.ts";
import { TourManager } from "./manager.ts";

const manager = new TourManager();

/** The REST writes made so far, chained; never rejects. */
let writes: Promise<void> = Promise.resolve();

/** A role change asked for the tours while one ran: fetch them after it. */
let refreshPending = false;

/** Record a completed / dismissed / reset tour on the server, in order. */
function record(
  endpoint: "complete" | "dismiss" | "reset",
  tourId: string,
): void {
  const url = `${tourStore().state.config.restUrl}${endpoint}`;
  writes = writes.then(() =>
    tourFetch(url, isRecord, { method: "POST", body: { tourId } }).then(
      () => undefined,
      () => undefined, // Silent: the client state is already right.
    ),
  );
}

/**
 * Replace the tours with the server's. Waits for the writes already made,
 * so the answer includes them. Kept as they are on failure.
 */
async function refresh(): Promise<void> {
  const { state } = tourStore();
  await writes;
  try {
    const data = await tourFetch(
      `${state.config.restUrl}scenarios`,
      isScenariosResponse,
    );
    state.scenarios = data.scenarios;
  } catch {
    // Silent: the current tours are an acceptable fallback.
  }
}

/**
 * Start `scenario`, unless a tour runs already or it has no steps. A
 * finished one (completed or dismissed) is reset first, here and on the
 * server, so retaking it is recorded like a first run.
 */
export function launch(scenario: TourScenario): void {
  const { state } = tourStore();
  if (state.activeTour !== null || scenario.steps.length === 0) return;

  if (scenario.completed || scenario.dismissed) {
    scenario.completed = false;
    scenario.dismissed = false;
    record("reset", scenario.id);
  }

  state.activeTour = scenario.id;
  manager.start(scenario);
}

/** Mark the running tour finished, from the manager's Shepherd events. */
function finish(endpoint: "complete" | "dismiss"): void {
  const { state } = tourStore();
  const tourId = state.activeTour;
  if (tourId === null) return;

  const scenario = state.scenarios[tourId];
  if (scenario) {
    if (endpoint === "complete") scenario.completed = true;
    else scenario.dismissed = true;
  }
  state.activeTour = null;
  record(endpoint, tourId);

  if (refreshPending) {
    refreshPending = false;
    void refresh();
  }
}

export const tourActions = {
  /** A trigger button: starts the tour its data-tour-id names. */
  startTour(): void {
    const tourId = getElement().ref?.dataset.tourId;
    const scenario = tourId ? tourStore().state.scenarios[tourId] : undefined;
    if (scenario) launch(scenario);
  },

  /**
   * The sidebar trigger: the first tour not yet finished, else the first
   * tour (a retake).
   */
  startFirstAvailable(): void {
    const scenarios = Object.values(tourStore().state.scenarios);
    const target =
      scenarios.find((s) => !s.completed && !s.dismissed) ?? scenarios[0];
    if (target) launch(target);
  },

  /** Shepherd's 'complete' (the last step's Done). */
  completeTour(): void {
    finish("complete");
  },

  /** Shepherd's 'cancel' (Skip, the close icon, Esc). */
  dismissTour(): void {
    finish("dismiss");
  },

  /**
   * Re-fetch the tours after a profile save changed the user's role: the
   * old role's tours go, the new role's come. During a tour (Enter in the
   * highlighted name field submits the profile form) it waits for the end.
   */
  async refreshScenarios(): Promise<void> {
    if (tourStore().state.activeTour !== null) {
      refreshPending = true;
      return;
    }
    await refresh();
  },
};
