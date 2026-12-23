/**
 * The photo slot of a block item in the editor canvas: a MediaPlaceholder
 * while the attachment ID is 0, then the image in render.php's markup
 * (`{block}__photo` > `img.{block}__image`). Replacing or removing it is the
 * shared "Media" sidebar panel's job (editor-controls.tsx).
 *
 * Bundled into each block's build/editor.js that imports it. No __() here:
 * the i18n tool maps strings to one block's bundle by file, so callers pass
 * their translated labels in.
 *
 * File: inc/blocks/Assets/lib/photo.tsx
 */

import { MediaPlaceholder } from "@wordpress/block-editor";
import type { MediaItem } from "@wordpress/block-editor";
import { store as coreStore } from "@wordpress/core-data";
import { useSelect } from "@wordpress/data";

type PhotoProps = {
  /** BEM block, e.g. "accordion-two-photo". */
  block: string;
  /** Attachment ID; 0 = none yet. */
  id: number;
  /** Translated placeholder title and instructions. */
  title: string;
  instructions: string;
  /** Adds `{block}__photo--{modifier}` to the figure. */
  modifier?: string | number;
  onSelect: (media: MediaItem) => void;
};

export default function Photo({
  block,
  id,
  title,
  instructions,
  modifier,
  onSelect,
}: PhotoProps) {
  const media = useSelect(
    (select) => (id ? select(coreStore).getMedia(id) : null),
    [id],
  );

  if (!id) {
    return (
      <MediaPlaceholder
        className={`${block}__photo-placeholder`}
        icon="format-image"
        labels={{ title, instructions }}
        allowedTypes={["image"]}
        accept="image/*"
        onSelect={onSelect}
      />
    );
  }

  const sizes = media?.media_details?.sizes ?? {};
  const src = sizes.medium?.source_url || media?.source_url;

  if (!src) {
    return null; // media entity still loading
  }

  const className =
    modifier === undefined
      ? `${block}__photo`
      : `${block}__photo ${block}__photo--${modifier}`;

  return (
    <figure className={className}>
      <img
        className={`${block}__image`}
        src={src}
        alt={media?.alt_text || ""}
      />
    </figure>
  );
}
