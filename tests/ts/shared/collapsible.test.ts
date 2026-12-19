/**
 * The "Show N more / Show less" lists (Shared\View\CollapsibleList).
 *
 * File: tests/ts/shared/collapsible.test.ts
 */
import { describe, expect, it } from "vite-plus/test";
import { collapsibleActions } from "../../../inc/shared/Assets/collapsible/actions.ts";
import {
  collapsibleGetters,
  type CollapsibleContext,
} from "../../../inc/shared/Assets/collapsible/getters.ts";
import { fake } from "../support/interactivity.ts";

const list = (): CollapsibleContext => ({
  isExpanded: false,
  labelMore: "Show 3 more",
  labelLess: "Show less",
});

const shown = () => [
  collapsibleGetters.isCollapsibleExpanded,
  collapsibleGetters.collapsibleToggleLabel,
];

describe("toggleCollapsible", () => {
  it("expands and collapses the list, and the label follows", () => {
    fake.context = list();
    expect(shown()).toEqual([false, "Show 3 more"]);
    collapsibleActions.toggleCollapsible();
    expect(shown()).toEqual([true, "Show less"]);
    collapsibleActions.toggleCollapsible();
    expect(shown()).toEqual([false, "Show 3 more"]);
  });

  it("leaves the page's other lists alone", () => {
    const other = list();
    fake.context = list();
    collapsibleActions.toggleCollapsible();
    fake.context = other;
    expect(shown()).toEqual([false, "Show 3 more"]);
  });
});
