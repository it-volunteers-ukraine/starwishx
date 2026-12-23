/**
 * Block names and the item's attribute shape, shared by the editor script,
 * the item edit component and the ACF transform. The server registers both
 * blocks from block.json; JS only adds edit/save/transforms by name.
 *
 * File: inc/blocks/accordion-two-photo/editor/names.ts
 */

export const PARENT = "starwishx/accordion-two-photo";
export const ITEM = "starwishx/accordion-two-photo-item";

/** accordion-two-photo-item/block.json "attributes" (the parent has none). */
export type ItemAttributes = {
  title: string;
  text: string;
  /** "control": "media". */
  photo1Id: number;
  /** "control": "media". */
  photo2Id: number;
};
