/**
 * starwishx/accordion-two-photo-item — edit component.
 *
 * Inline editing where the content lives: RichText for the title (plain) and
 * the text (bold / italic / link, line breaks), and a MediaPlaceholder in each
 * empty photo slot (Assets/lib/photo.tsx). Replacing or removing a chosen
 * photo happens in the shared "Media" sidebar panel (the photo attributes carry "control": "media").
 * The markup mirrors render.php so build/style.css styles the canvas.
 *
 * File: inc/blocks/accordion-two-photo/editor/item.tsx
 */

import { RichText, useBlockProps } from "@wordpress/block-editor";
import type { BlockEditProps } from "@wordpress/blocks";
import { __, sprintf } from "@wordpress/i18n";

import Photo from "../../Assets/lib/photo.tsx";
import type { ItemAttributes } from "./names.ts";

export default function ItemEdit({
  attributes,
  setAttributes,
}: BlockEditProps<ItemAttributes>) {
  const { title, text, photo1Id, photo2Id } = attributes;
  const blockProps = useBlockProps({ className: "accordion-two-photo__item" });
  // Provided by BlocksCore (inline data of the shared editor helper); read at
  // render time so script order never matters.
  const spriteUrl = window.starwishxBlockEditor?.spriteUrl;
  const photoTitle = (slot: number) => {
    /* translators: %d: photo slot number */
    return sprintf(__("Photo %d", "starwishx"), slot);
  };
  const photoInstructions = __("Portrait photo, 3:4 works best.", "starwishx");

  return (
    <li {...blockProps}>
      <div className="accordion-two-photo__heading">
        <RichText
          tagName="h2"
          className="h2-big accordion-two-photo__title"
          value={title}
          onChange={(value) => setAttributes({ title: value })}
          allowedFormats={[]}
          disableLineBreaks
          placeholder={__("Title", "starwishx")}
        />
      </div>
      <div className="accordion-two-photo__content">
        <RichText
          tagName="p"
          className="accordion-two-photo__text"
          value={text}
          onChange={(value) => setAttributes({ text: value })}
          allowedFormats={["core/bold", "core/italic", "core/link"]}
          placeholder={__("Text", "starwishx")}
        />
        <div className="accordion-two-photo__photos">
          <Photo
            block="accordion-two-photo"
            id={photo1Id}
            modifier={1}
            title={photoTitle(1)}
            instructions={photoInstructions}
            onSelect={(media) =>
              setAttributes({ photo1Id: Number(media?.id) || 0 })
            }
          />
          <Photo
            block="accordion-two-photo"
            id={photo2Id}
            modifier={2}
            title={photoTitle(2)}
            instructions={photoInstructions}
            onSelect={(media) =>
              setAttributes({ photo2Id: Number(media?.id) || 0 })
            }
          />
          {spriteUrl && (
            <svg
              className="accordion-two-photo__icon"
              width="24"
              height="24"
              aria-hidden="true"
              focusable="false"
            >
              <use href={`${spriteUrl}#icon-stars-gradient`} />
            </svg>
          )}
        </div>
      </div>
    </li>
  );
}
