/**
 * Tour Manager — Shepherd.js orchestration
 *
 * Bridges the reactive iAPI world with imperative Shepherd: builds the
 * steps from the hydrated scenario, and before each step switches the
 * Launchpad panel / view it needs and waits for its target to render.
 *
 * Shepherd is TourCore's CDN script module "shepherd" (the stores lane maps
 * "shepherd.js" to it); the shepherd.js devDependency, pinned to the same
 * version, only provides the types.
 *
 * File: inc/tour/Assets/tour/manager.ts
 */
import Shepherd from "shepherd.js";
import type { StepOptions, StepOptionsButton, Tour } from "shepherd.js";
import { historyState, isRecord } from "../../../shared/Assets/store-utils.ts";
import { launchpadStore, tourStore } from "../stores.ts";
import type { TourScenario, TourState, TourStep } from "../types.ts";

/**
 * Touch-input detection for the focus workaround in start(). Mirrors the
 * coarse-pointer test in opportunities/actions.ts openDatePicker: touch
 * laptops with a mouse register a fine pointer and stay on the desktop
 * path, where Shepherd's a11y focus is kept.
 */
const isTouchDevice =
  typeof navigator !== "undefined" &&
  (navigator.maxTouchPoints > 0 ||
    (typeof matchMedia === "function" &&
      matchMedia("(pointer: coarse)").matches));

/** Is the element there and shown (not hidden, not in a hidden subtree)? */
function isShown(selector: string): boolean {
  const el = document.querySelector(selector);
  return el instanceof HTMLElement && !el.hidden && el.offsetParent !== null;
}

export class TourManager {
  private readonly tourState: TourState;
  private tour: Tour | null = null;

  constructor(tourState: TourState) {
    this.tourState = tourState;
  }

  /** Build and start a tour from its hydrated scenario. */
  start(scenario: TourScenario): void {
    this.cleanup();

    const { messages } = this.tourState.config;
    const tour = new Shepherd.Tour({
      useModalOverlay: true,
      defaultStepOptions: {
        classes: "sw-tour-step",
        scrollTo: { behavior: "smooth", block: "center" },
        cancelIcon: { enabled: true },
        modalOverlayOpeningPadding: 8,
        modalOverlayOpeningRadius: 8,
      },
    });
    this.tour = tour;

    const { steps } = scenario;
    steps.forEach((stepDef, index) => {
      const isFirst = index === 0;
      const isLast = index === steps.length - 1;

      const buttons: StepOptionsButton[] = [
        isFirst
          ? {
              text: messages.skip,
              action: "cancel",
              classes: "sw-tour-btn sw-tour-btn--skip",
              secondary: true,
            }
          : {
              text: messages.prev,
              action: "back",
              classes: "sw-tour-btn sw-tour-btn--prev",
              secondary: true,
            },
        isLast
          ? {
              text: messages.finish,
              action: "complete",
              classes: "sw-tour-btn sw-tour-btn--finish",
            }
          : {
              text: messages.next,
              action: "next",
              classes: "sw-tour-btn sw-tour-btn--next",
            },
      ];

      const tourState = this.tourState;
      const options: StepOptions = {
        id: stepDef.id,
        title: stepDef.title,
        text: stepDef.text,
        buttons,
        // Panel / view switching and DOM readiness.
        beforeShowPromise: () => this.prepareStep(stepDef),
        when: {
          show() {
            tourState.activeStepIndex = index;
            // shepherd-issues #1143: on touch devices the step re-asserted
            // focus on every resize - including the one the on-screen
            // keyboard opening causes - and dismissed the keyboard. The
            // step element's focus() is neutralised so inputs keep focus.
            // Desktop a11y (focus trap, step announcement) is untouched.
            // Shepherd 16 positions steps itself and seems to focus only
            // on the first render: drop this once a phone confirms it.
            if (isTouchDevice) {
              const stepEl = this.getElement();
              if (stepEl) stepEl.focus = () => {};
            }
          },
        },
      };

      // Centered modal steps have no target.
      if (stepDef.attachTo) {
        options.attachTo = {
          element: stepDef.attachTo.element,
          on: stepDef.attachTo.on ?? "bottom",
        };
      }

      // Extra cutouts in the overlay, without a tooltip.
      if (stepDef.extraHighlights?.length) {
        options.extraHighlights = stepDef.extraHighlights;
      }

      // Advance when the user does the step's action on the page (clicking
      // the highlighted button) instead of Next. Both paths reach the same
      // next step: prepareStep() is a no-op for a view already showing.
      if (stepDef.advanceOn) {
        options.advanceOn = { ...stepDef.advanceOn };
      }

      // A conditional step is skipped (both directions) while its launchpad
      // state path is falsy, or truthy with conditionNegate.
      const { condition } = stepDef;
      if (condition) {
        const negate = stepDef.conditionNegate ?? false;
        options.showOn = () => this.evaluateCondition(condition, negate);
      }

      tour.addStep(options);
    });

    // Lifecycle events -> store actions.
    tour.on("complete", () => tourStore().actions.completeTour());
    tour.on("cancel", () => tourStore().actions.dismissTour());

    void tour.start();
  }

  /**
   * Get the DOM ready before a step shows: switch to its panel (waiting for
   * a lazy panel's data), then its view, then wait for its target.
   */
  private async prepareStep(stepDef: TourStep): Promise<void> {
    const launchpad = launchpadStore();
    const target = stepDef.attachTo?.element;

    if (stepDef.panel && launchpad.state.activePanel !== stepDef.panel) {
      launchpad.actions.setActivePanel(stepDef.panel, { pushHistory: false });
      await this.waitForPanel(stepDef.panel);
    }

    if (stepDef.view) {
      if (stepDef.panel === "profile" && stepDef.view === "profile") {
        // The profile panel's edit mode is state, not ?view.
        const profile = launchpad.state.panels.profile;
        if (!(profile?._loaded && profile.isEditing)) {
          launchpad.actions.profile.startEdit();
          await this.waitForElement(target, 2000);
        }
      } else {
        // The other panels route ?view. historyState() keeps the entry's
        // wpInteractivityId: without it Back reloads the page.
        const url = new URL(window.location.href);
        if (url.searchParams.get("view") !== stepDef.view) {
          url.searchParams.set("view", stepDef.view);
          window.history.replaceState(historyState({}), "", url);
          launchpad.actions.syncStateFromUrl();
          await this.waitForElement(target, 2000);
        }
      }
    }

    await this.waitForElement(target, 3000);
  }

  /**
   * Wait for a panel's data to load. Polled once a frame: the iAPI proxies
   * can't be observed from outside a directive. Resolves on timeout too -
   * a step without its target beats a tour that hangs.
   */
  private waitForPanel(panelId: string, timeout = 5000): Promise<void> {
    return new Promise((resolve) => {
      const launchpad = launchpadStore();
      const start = Date.now();
      const check = () => {
        const panel = launchpad.state.panels[panelId];
        if (
          (panel?._loaded && !panel.isLoading) ||
          Date.now() - start > timeout
        ) {
          resolve();
          return;
        }
        requestAnimationFrame(check);
      };
      check();
    });
  }

  /**
   * Wait for an element to render and show, watching the DOM the iAPI
   * updates. Resolves on timeout too.
   */
  private waitForElement(
    selector: string | undefined,
    timeout = 3000,
  ): Promise<void> {
    return new Promise((resolve) => {
      if (!selector || isShown(selector)) {
        resolve();
        return;
      }

      const done = () => {
        observer.disconnect();
        clearTimeout(timer);
        resolve();
      };
      const observer = new MutationObserver(() => {
        if (isShown(selector)) done();
      });
      observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ["hidden"],
      });
      const timer = setTimeout(done, timeout);
    });
  }

  /**
   * Read a dot path in the launchpad state, e.g.
   * "panels.opportunities.isLocked".
   */
  private evaluateCondition(path: string, negate: boolean): boolean {
    let value: unknown = launchpadStore().state;
    for (const key of path.split(".")) {
      value = isRecord(value) ? value[key] : undefined;
    }
    return negate ? !value : Boolean(value);
  }

  private cleanup(): void {
    if (!this.tour) return;
    // Listeners off first: replacing a tour isn't a dismissal.
    this.tour.off("complete");
    this.tour.off("cancel");
    void this.tour.cancel();
    this.tour = null;
  }
}
