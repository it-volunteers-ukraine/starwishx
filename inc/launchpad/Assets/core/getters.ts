/**
 * Launchpad Store — Core Getters
 *
 * Computed state shared by the panels, mixed into state with extendState():
 * 'this' is the state proxy (ThisType below).
 *
 * File: inc/launchpad/Assets/core/getters.ts
 */

import { invalidFields } from "../../../shared/Assets/store-utils.ts";
import type { CoreGetters, LaunchpadState } from "../types.ts";
import { loadedPanel } from "../utils.ts";

export const coreGetters = {
  /**
   * Which fields of the two forms have an inline error, for aria-invalid
   * (AbstractPanel::invalidAttributes()). Empty until the panel has loaded,
   * and while it is locked.
   */
  get invalid(): CoreGetters["invalid"] {
    return {
      opportunities: invalidFields(
        loadedPanel(this, "opportunities")?.fieldErrors ?? {},
      ),
      profile: invalidFields(loadedPanel(this, "profile")?.fieldErrors ?? {}),
    };
  },
} satisfies CoreGetters & ThisType<LaunchpadState>;
