/**
 * Tour Store — Types
 *
 * The PHP side of each type is named on it. The hydrated state's shape is
 * pinned in tests/fixtures/tour-state.json (tests/php/Tour/StateContractTest
 * on the PHP side, tests/ts/tour/contract.test.ts here): change a field in
 * one place and a test fails until the other follows.
 *
 * File: inc/tour/Assets/types.ts
 */
import type { PopperPlacement } from "shepherd.js";
import type { tourActions } from "./tour/actions.ts";

/**
 * One step - Tour\Core\TourStep::toArray(). The optional keys are sent only
 * when the scenario sets them.
 */
export interface TourStep {
  id: string;
  /** Translated; Shepherd renders it as HTML. */
  title: string;
  /** Translated; Shepherd renders it as HTML. */
  text: string;
  /** null: a centered step with no target. `on`: Tour\Enums\Placement. */
  attachTo: { element: string; on: PopperPlacement } | null;
  /** The Launchpad panel to switch to before showing; null: stay. */
  panel: string | null;
  /** The view within the panel (?view=, or "profile" = profile edit mode). */
  view: string | null;
  /** A dot path into the launchpad state; a falsy value skips the step. */
  condition?: string;
  conditionNegate?: boolean;
  /** More cutouts in the overlay, without a tooltip. */
  extraHighlights?: string[];
  /** Advance when the user does this on the page (Shepherd's advanceOn). */
  advanceOn?: { selector: string; event: string };
}

/** One tour - TourCore::buildScenarioData(). */
export interface TourScenario {
  id: string;
  label: string;
  /** Where it applies ("launchpad"). */
  context: string;
  steps: TourStep[];
  completed: boolean;
  dismissed: boolean;
}

/** TourCore::getInitialState() 'config' */
export interface TourConfig {
  nonce: string;
  restUrl: string;
  messages: {
    next: string;
    prev: string;
    finish: string;
    skip: string;
    startTour: string;
    retakeTour: string;
  };
}

/**
 * What PHP hydrates: TourCore::getInitialState(). None of it has a client
 * default - store() merges client state over the server's, so a default
 * would replace it.
 */
export interface TourServerState {
  config: TourConfig;
  /**
   * By id: the tours this user's role gets. An empty list arrives as `[]`
   * (PHP's empty array), which Object.keys/values read as no tours.
   */
  scenarios: Record<string, TourScenario>;
}

/** State only the client has (tour-store.ts declares it). */
export interface TourClientState {
  /** The running tour's id; null while none runs. */
  activeTour: string | null;
}

export interface TourGetters {
  /** Any tour exists (finished ones can be retaken). */
  readonly showStartButton: boolean;
  /** Any tour was completed. */
  readonly canRetake: boolean;
  /** "Take a Tour" or "Retake Tour". */
  readonly triggerLabel: string;
}

export type TourState = TourServerState & TourClientState & TourGetters;

export type TourActions = typeof tourActions;

export interface TourStore {
  state: TourState;
  actions: TourActions;
}

// --- REST responses (inc/tour/Api/TourController.php) ---------------------

/** GET tour/v1/scenarios */
export interface ScenariosResponse {
  scenarios: Record<string, TourScenario>;
}
