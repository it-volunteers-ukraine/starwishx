/**
 * Shared Store - Collapsible List
 *
 * The "Show N more / Show less" lists of Shared\View\CollapsibleList. Each
 * list's own state is in its data-wp-context, so several on one page are
 * independent.
 *
 * The logic is in collapsible/ (tests/ts imports that, not this file).
 *
 * File: inc/shared/Assets/collapsible-store.ts
 */
import { store } from "@wordpress/interactivity";
import { collapsibleActions } from "./collapsible/actions.ts";
import { collapsibleGetters } from "./collapsible/getters.ts";

store("shared", {
  state: collapsibleGetters,
  actions: collapsibleActions,
});
