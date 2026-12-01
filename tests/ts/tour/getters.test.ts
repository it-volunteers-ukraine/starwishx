/**
 * The tour store's getters: the trigger button's visibility and label.
 *
 * File: tests/ts/tour/getters.test.ts
 */
import { describe, expect, it } from "vite-plus/test";
import { installTour, scenario } from "../support/tour.ts";

describe("tour getters", () => {
  it("show the trigger while any tour exists", () => {
    expect(installTour().showStartButton).toBe(true);
    expect(installTour({}).showStartButton).toBe(false);
  });

  it("read PHP's empty array as no tours", () => {
    const state = installTour();
    // What wp_json_encode() makes of an empty scenarios array.
    Object.assign(state, { scenarios: [] });
    expect(state.showStartButton).toBe(false);
    expect(state.canRetake).toBe(false);
  });

  it("offer a retake once a tour was completed", () => {
    const fresh = installTour();
    expect(fresh.canRetake).toBe(false);
    expect(fresh.triggerLabel).toBe("Take a Tour");

    const done = installTour({ a: scenario("a", { completed: true }) });
    expect(done.canRetake).toBe(true);
    expect(done.triggerLabel).toBe("Retake Tour");
  });

  it("don't count a dismissed tour as completed", () => {
    expect(
      installTour({ a: scenario("a", { dismissed: true }) }).canRetake,
    ).toBe(false);
  });

  it("fall back to English labels when a message is empty", () => {
    const state = installTour();
    state.config.messages.startTour = "";
    expect(state.triggerLabel).toBe("Take a Tour");
    state.scenarios["launchpad-intro"]!.completed = true;
    state.config.messages.retakeTour = "";
    expect(state.triggerLabel).toBe("Retake Tour");
  });
});
