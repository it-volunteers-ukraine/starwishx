/**
 * Reading a legacy ACF block's fields in a "Transform to → …" transform.
 *
 * ACF stores the block fields and repeater rows flat in the block comment's
 * `data` attribute (`accordion` = row count, `accordion_{i}_title`, …); every
 * value arrives untyped, mostly as strings.
 *
 * File: inc/blocks/Assets/lib/acf-data.ts
 */

import type { Attributes } from "@wordpress/blocks";

export type AcfData = Record<string, unknown>;

/** The `data` attribute of an ACF block, or {} when it has none. */
export const acfData = (attributes: Attributes) =>
  (attributes.data ?? {}) as AcfData;

/** Strings and numbers as text; anything else (null, arrays, …) as "". */
export const str = (value: unknown) =>
  typeof value === "string" || typeof value === "number" ? String(value) : "";

/** A positive integer (row count, attachment or term ID), else 0. */
export const int = (value: unknown) => {
  const n = parseInt(str(value), 10);
  return Number.isFinite(n) && n > 0 ? n : 0;
};

/** ACF true/false fields: true, 1 or "1". */
export const bool = (value: unknown) =>
  value === true || value === 1 || value === "1";
