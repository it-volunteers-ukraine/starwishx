/**
 * starwishx/accordion-opportunities-item — edit component.
 *
 * The category is picked in the shared "Category" sidebar panel (the termId
 * attribute carries "control": "term"); its name is looked up in the term
 * list BlocksCore inlines, so the canvas needs no REST request. The
 * description is edited inline (RichText), the photo through a
 * MediaPlaceholder in the empty slot (Assets/lib/photo.tsx) and the shared
 * "Media" panel afterwards.
 * The markup mirrors render.php so build/style.css + build/editor.css style
 * the canvas (every item shown open).
 *
 * File: inc/blocks/accordion-opportunities/editor/item.tsx
 */

import { RichText, useBlockProps } from "@wordpress/block-editor";
import type { BlockEditProps } from "@wordpress/blocks";
import { __ } from "@wordpress/i18n";

import Photo from "../../Assets/lib/photo.tsx";
import { TERM_LIST_KEY } from "./names.ts";
import type { ItemAttributes } from "./names.ts";

function termName(termId: number) {
  const terms = window.starwishxBlockEditor?.terms?.[TERM_LIST_KEY] ?? [];
  const term = terms.find((entry) => Number(entry.id) === Number(termId));
  return term ? term.name : "";
}

export default function ItemEdit({
  attributes,
  setAttributes,
}: BlockEditProps<ItemAttributes>) {
  const { termId, description, photoId } = attributes;
  const blockProps = useBlockProps({
    className: "accordion-opportunities__item",
  });
  const name = termName(termId);

  return (
    <li {...blockProps}>
      <div className="accordion-opportunities__heading-row">
        <span className="accordion-opportunities__toggle" aria-hidden="true" />
        <h3 className="h5 accordion-opportunities__item-title">
          {name || (
            <em>{__("Choose a category in the sidebar", "starwishx")}</em>
          )}
        </h3>
      </div>
      <div className="accordion-opportunities__content">
        <div className="accordion-opportunities__body">
          <RichText
            tagName="p"
            className="accordion-opportunities__description"
            value={description}
            onChange={(value) => setAttributes({ description: value })}
            allowedFormats={["core/bold", "core/italic", "core/link"]}
            placeholder={__("Description", "starwishx")}
          />
        </div>
        <Photo
          block="accordion-opportunities"
          id={photoId}
          title={__("Photo", "starwishx")}
          instructions={__("Portrait photo, 3:4 works best.", "starwishx")}
          onSelect={(media) =>
            setAttributes({ photoId: Number(media?.id) || 0 })
          }
        />
      </div>
    </li>
  );
}
