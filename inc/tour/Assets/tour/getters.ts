/**
 * Tour Store — Getters
 *
 * Mixed into the client state with extendState(), so `this` is the reactive
 * state. `scenarios` may arrive as `[]` (PHP's empty array): Object.keys()
 * and Object.values() read both alike.
 *
 * File: inc/tour/Assets/tour/getters.ts
 */
import type { TourGetters, TourState } from "../types.ts";

export const tourGetters = {
  get showStartButton(): boolean {
    return Object.keys(this.scenarios).length > 0;
  },

  get canRetake(): boolean {
    return Object.values(this.scenarios).some((s) => s.completed);
  },

  /** The labels are PHP's (TourCore::getInitialState()), translated. */
  get triggerLabel(): string {
    const { messages } = this.config;
    return this.canRetake ? messages.retakeTour : messages.startTour;
  },
} satisfies TourGetters & ThisType<TourState>;
