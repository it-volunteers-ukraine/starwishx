/**
 * Tour state as PHP hydrates it (TourCore::getInitialState()), for the
 * store code under test. A fresh copy for every test: the store mutates it.
 *
 * File: tests/ts/support/tour.ts
 */
import { extendState } from "../../../inc/shared/Assets/store-utils.ts";
import { tourGetters } from "../../../inc/tour/Assets/tour/getters.ts";
import type {
  TourClientState,
  TourScenario,
  TourServerState,
  TourState,
  TourStep,
} from "../../../inc/tour/Assets/types.ts";
import { fake } from "./interactivity.ts";

export const REST_URL = "https://site.test/wp-json/tour/v1/";

/** A step with no target and no switching: what every step has. */
export function step(id: string, overrides: Partial<TourStep> = {}): TourStep {
  return {
    id,
    title: `Title ${id}`,
    text: `Text ${id}`,
    attachTo: null,
    panel: null,
    view: null,
    ...overrides,
  };
}

/** A scenario as TourCore::buildScenarioData() sends it. */
export function scenario(
  id: string,
  overrides: Partial<TourScenario> = {},
): TourScenario {
  return {
    id,
    label: `Tour ${id}`,
    context: "launchpad",
    steps: [step(`${id}-1`)],
    completed: false,
    dismissed: false,
    ...overrides,
  };
}

export function serverState(
  scenarios: Record<string, TourScenario> = {
    "launchpad-intro": scenario("launchpad-intro"),
  },
): TourServerState {
  return {
    config: {
      nonce: "nonce-1",
      restUrl: REST_URL,
      messages: {
        next: "Next",
        prev: "Back",
        finish: "Done",
        skip: "Skip tour",
        startTour: "Take a Tour",
        retakeTour: "Retake Tour",
      },
    },
    scenarios,
  };
}

/**
 * Install a fresh tour store and return its state: the server's state, the
 * client state (as tour-store.ts declares it) and the real getters.
 */
export function installTour(
  scenarios?: Record<string, TourScenario>,
): TourState {
  const client: TourClientState = { activeTour: null };
  const state = extendState(
    { ...serverState(scenarios), ...client },
    tourGetters,
  );
  fake.stores.set("tour", state);
  return state;
}
