/**
 * Tour Interactivity API Store
 *
 * Registers the 'tour' namespace: the trigger buttons in the Launchpad
 * (templates/page-launchpad.php, OpportunitiesPanel) and the first-visit
 * auto-start. Shepherd is driven by tour/manager.ts.
 *
 * State is hydrated by TourCore::getInitialState(): `config` and the
 * user's `scenarios`. Neither has a client default - store() merges client
 * state over the server's, so a default would replace it. The client adds
 * which tour runs (`activeTour`), and the getters.
 *
 * The logic is in tour/ (tests/ts imports those, not this file).
 *
 * File: inc/tour/Assets/tour-store.ts
 */
import { store } from "@wordpress/interactivity";
import { extendState } from "../../shared/Assets/store-utils.ts";
import { launch, tourActions } from "./tour/actions.ts";
import { tourGetters } from "./tour/getters.ts";
import type { TourClientState, TourStore } from "./types.ts";

/** The tour a first-time Launchpad visitor gets without asking. */
const INTRO_TOUR = "launchpad-intro";
/** Lets the Launchpad hydrate fully before the overlay shows, in ms. */
const AUTO_START_DELAY = 1500;

const clientState: TourClientState = { activeTour: null };

const { state } = store<TourStore>("tour", {
  state: extendState(clientState, tourGetters),
  actions: tourActions,
});

/** Start the intro tour for a user who never finished or skipped it. */
function autoStart(): void {
  const intro = state.scenarios[INTRO_TOUR];
  if (intro && !intro.completed && !intro.dismissed) launch(intro);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", () =>
    setTimeout(autoStart, AUTO_START_DELAY),
  );
} else {
  setTimeout(autoStart, AUTO_START_DELAY);
}
