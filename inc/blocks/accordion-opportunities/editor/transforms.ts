/**
 * "Transform to → Accordion opportunities" for the legacy ACF block.
 *
 * ACF stores the block fields and the repeater rows flat in the block
 * comment's `data` attribute: `suptitle`, `header`, `btn_text`,
 * `mode_click_for_touch`, `accordion` = row count and per row
 * `accordion_{i}_accordion_opportunity_category` (term ID),
 * `accordion_{i}_description`, `accordion_{i}_photo` (attachment ID).
 * `btn_page` holds a page ID, not a URL, so the button falls back to the
 * opportunities archive — which is what the home page links to anyway.
 *
 * File: inc/blocks/accordion-opportunities/editor/transforms.ts
 */

import { createBlock } from "@wordpress/blocks";
import type { BlockSettings } from "@wordpress/blocks";

import { acfData, str, int, bool } from "../../Assets/lib/acf-data.ts";
import { ITEM, PARENT } from "./names.ts";
import type { ItemAttributes, ParentAttributes } from "./names.ts";

const transforms: BlockSettings<ParentAttributes>["transforms"] = {
  from: [
    {
      type: "block",
      blocks: ["acf/accordion-opportunities"],
      transform: (attributes) => {
        const data = acfData(attributes);
        const items = Array.from({ length: int(data.accordion) }, (_, i) =>
          createBlock(ITEM, {
            termId: int(data[`accordion_${i}_accordion_opportunity_category`]),
            description: str(data[`accordion_${i}_description`]),
            photoId: int(data[`accordion_${i}_photo`]),
          } satisfies ItemAttributes),
        );

        return createBlock(
          PARENT,
          {
            suptitle: str(data.suptitle),
            header: str(data.header),
            buttonText: str(data.btn_text),
            buttonUrl: "",
            clickForTouch: bool(data.mode_click_for_touch),
          } satisfies ParentAttributes,
          items,
        );
      },
    },
  ],
};

export default transforms;
