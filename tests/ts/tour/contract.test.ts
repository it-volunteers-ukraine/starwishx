/**
 * The PHP <-> TS contract for what the tour store receives.
 *
 * tests/fixtures/tour-state.json is the shape PHP sends, pinned by
 * tests/php/Tour/StateContractTest.php: the hydrated state for a subscriber
 * and a contributor, and the GET scenarios response. Here the TS side is
 * held to the same file, through samples typed by types.ts:
 *
 * - the state around the steps must equal the fixture's shape;
 * - every step PHP sends must fit TourStep: the keys of a minimal step
 *   present, no key a full step lacks, each value of the full step's type
 *   (or null, where the minimal step has null).
 *
 * File: tests/ts/tour/contract.test.ts
 */
import { describe, expect, it } from "vite-plus/test";
// An ES2025 JSON module. Read as unknown: the test is about its shape.
import fixtureJson from "../../fixtures/tour-state.json" with { type: "json" };
import { isRecord } from "../../../inc/shared/Assets/store-utils.ts";
import type {
  ScenariosResponse,
  TourServerState,
  TourStep,
} from "../../../inc/tour/Assets/types.ts";
import { scenario, serverState, step } from "../support/tour.ts";

const fixture: unknown = fixtureJson;

/** Keys and JSON value types, as StateContractTest::shape() writes them. */
function shape(value: unknown): unknown {
  if (value === null) return "null";
  if (Array.isArray(value)) return value.map(shape);
  if (isRecord(value)) {
    return Object.fromEntries(
      Object.entries(value).map(([key, item]) => [key, shape(item)]),
    );
  }
  return typeof value;
}

/** The fixture's object at `path`, or a failed expectation. */
function section(...path: string[]): Record<string, unknown> {
  let value: unknown = fixture;
  for (const key of path) value = isRecord(value) ? value[key] : undefined;
  if (!isRecord(value))
    throw new Error(`fixture has no "${path.join(".")}" object`);
  return value;
}

/** A shape with each array collapsed to its distinct element shapes. */
function collapse(value: unknown): unknown {
  if (Array.isArray(value)) {
    const items = value.map(collapse);
    return items.filter(
      (item, i) =>
        items.findIndex(
          (other) => JSON.stringify(other) === JSON.stringify(item),
        ) === i,
    );
  }
  return isRecord(value)
    ? Object.fromEntries(
        Object.entries(value).map(([key, item]) => [key, collapse(item)]),
      )
    : value;
}

/** A scenarios record (shape) with every scenario's steps emptied. */
function withoutSteps(
  scenarios: Record<string, unknown>,
): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(scenarios).map(([id, item]) => [
      id,
      isRecord(item) ? { ...item, steps: [] } : item,
    ]),
  );
}

/** Every step shape in a scenarios record (shape). */
function stepsOf(
  scenarios: Record<string, unknown>,
): Record<string, unknown>[] {
  return Object.values(scenarios).flatMap((item) =>
    isRecord(item) && Array.isArray(item.steps)
      ? item.steps.filter(isRecord)
      : [],
  );
}

/** Every optional key filled: the most a step can carry. */
const fullStep: Required<TourStep> = {
  ...step("full"),
  attachTo: { element: ".target", on: "bottom" },
  panel: "opportunities",
  view: "add",
  condition: "panels.opportunities.isLocked",
  conditionNegate: true,
  extraHighlights: [".extra"],
  advanceOn: { selector: ".button", event: "click" },
};

/** What every step has; null where PHP may send null. */
const minimalStep: TourStep = step("minimal");

describe("tour contract", () => {
  for (const role of ["subscriber", "contributor"] as const) {
    it(`the ${role}'s hydrated state has the fixture's shape`, () => {
      const hydrated = section(role);
      const ids = Object.keys(section(role, "scenarios"));
      const sample: TourServerState = serverState(
        Object.fromEntries(ids.map((id) => [id, scenario(id, { steps: [] })])),
      );
      expect(shape(sample)).toEqual({
        ...hydrated,
        scenarios: withoutSteps(section(role, "scenarios")),
      });
    });
  }

  it("the scenarios response has the fixture's shape", () => {
    const ids = Object.keys(section("scenarios", "scenarios"));
    const sample: ScenariosResponse = {
      scenarios: Object.fromEntries(
        ids.map((id) => [id, scenario(id, { steps: [] })]),
      ),
    };
    expect(shape(sample)).toEqual({
      scenarios: withoutSteps(section("scenarios", "scenarios")),
    });
  });

  it("every step PHP sends fits TourStep", () => {
    const steps = ["subscriber", "contributor"].flatMap((role) =>
      stepsOf(section(role, "scenarios")),
    );
    expect(steps.length).toBeGreaterThan(0);

    const full = shape(fullStep);
    const minimal = shape(minimalStep);
    if (!isRecord(full) || !isRecord(minimal)) throw new Error("step samples");
    for (const sent of steps) {
      expect(Object.keys(sent)).toEqual(
        expect.arrayContaining(Object.keys(minimal)),
      );
      for (const [key, value] of Object.entries(sent)) {
        const allowed = [full[key], minimal[key]].filter(
          (v) => v !== undefined,
        );
        expect(allowed, `TourStep has no "${key}"`).not.toEqual([]);
        expect(allowed, `"${key}" is ${JSON.stringify(value)}`).toContainEqual(
          collapse(value),
        );
      }
    }
  });
});
