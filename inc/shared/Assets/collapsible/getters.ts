/**
 * Collapsible List - Getters and the context they read
 *
 * File: inc/shared/Assets/collapsible/getters.ts
 */
import { getContext } from "@wordpress/interactivity";

/** One list's data-wp-context (inc/shared/View/CollapsibleList.php). */
export interface CollapsibleContext {
  isExpanded: boolean;
  labelMore: string;
  labelLess: string;
}

export const collapsibleGetters = {
  get isCollapsibleExpanded(): boolean {
    return getContext<CollapsibleContext>().isExpanded;
  },

  get collapsibleToggleLabel(): string {
    const ctx = getContext<CollapsibleContext>();
    return ctx.isExpanded ? ctx.labelLess : ctx.labelMore;
  },
};
