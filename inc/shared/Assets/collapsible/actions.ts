/**
 * Collapsible List - Actions
 *
 * File: inc/shared/Assets/collapsible/actions.ts
 */
import { getContext } from "@wordpress/interactivity";
import type { CollapsibleContext } from "./getters.ts";

export const collapsibleActions = {
  toggleCollapsible(): void {
    const ctx = getContext<CollapsibleContext>();
    ctx.isExpanded = !ctx.isExpanded;
  },
};
