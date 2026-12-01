/**
 * Tour Store — Actions
 *
 * Starting a tour, and keeping the server's record (completed / dismissed)
 * in step. Every way in (a trigger button, the sidebar trigger, the
 * first-visit auto-start) goes through launch(); Shepherd itself is driven
 * by TourManager.
 *
 * The REST writes are fire-and-forget: the client state is already right,
 * and a failed write only means the tour may show again next visit.
 *
 * File: inc/tour/Assets/tour/actions.ts
 */
import { getElement } from "@wordpress/interactivity";
import { isRecord } from "../../../shared/Assets/store-utils.ts";
import { tourStore } from "../stores.ts";
import type { TourScenario } from "../types.ts";
import { isScenariosResponse, tourFetch } from "../utils.ts";
import { TourManager } from "./manager.ts";

/** Created on the first start: Shepherd is only touched when a tour runs. */
let manager: TourManager | null = null;

/** Record a completed / dismissed / reset tour on the server. */
function record(
  endpoint: "complete" | "dismiss" | "reset",
  tourId: string,
): void {
  const { config } = tourStore().state;
  tourFetch(`${config.restUrl}${endpoint}`, isRecord, {
    method: "POST",
    body: { tourId },
  }).catch(() => {
    // Silent: the client state is already right.
  });
}

/**
 * Start `scenario`: a finished one (completed or dismissed) is reset first,
 * here and on the server, so retaking it is recorded like a first run.
 */
export function launch(scenario: TourScenario): void {
  const { state } = tourStore();
  if (state.isRunning) return;

  if (scenario.completed || scenario.dismissed) {
    scenario.completed = false;
    scenario.dismissed = false;
    record("reset", scenario.id);
  }

  state.activeTour = scenario.id;
  state.isRunning = true;
  state.activeStepIndex = 0;

  manager ??= new TourManager(state);
  manager.start(scenario);
}

/** Mark the active tour finished, from the manager's Shepherd events. */
function finish(endpoint: "complete" | "dismiss"): void {
  const { state } = tourStore();
  const tourId = state.activeTour;
  if (!tourId) return;

  const scenario = state.scenarios[tourId];
  if (scenario) {
    if (endpoint === "complete") scenario.completed = true;
    else scenario.dismissed = true;
  }
  state.isRunning = false;
  state.activeTour = null;
  record(endpoint, tourId);
}

export const tourActions = {
  /** A trigger button: starts the tour its data-tour-id names. */
  startTour(): void {
    const { ref } = getElement();
    const tourId = ref?.dataset.tourId;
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
   * old role's tours go, the new role's come. Kept as they are on failure.
   */
  async refreshScenarios(): Promise<void> {
    const { state } = tourStore();
    if (state.isRunning) return;
    try {
      const data = await tourFetch(
        `${state.config.restUrl}scenarios`,
        isScenariosResponse,
      );
      state.scenarios = data.scenarios;
    } catch {
      // Silent: the current tours are an acceptable fallback.
    }
  },
};
