/**
 * Hand-written types for the slice of the block editor the theme's editor
 * scripts use. The build turns these imports into the wp.* globals WordPress
 * registers (tools/build/wp.ts), so nothing here ships; it only lets
 * `tsc -p inc/blocks` check the editor code without installing the
 * @wordpress/* packages and their React/emotion trees.
 *
 * Cover what the code calls, no more: when an editor script needs another
 * component or prop, add it here (shapes as in the Gutenberg handbook).
 *
 * File: inc/blocks/wp-editor.d.ts
 */

declare module "react/jsx-runtime" {
  export namespace JSX {
    interface Element {
      readonly type: unknown;
      readonly props: unknown;
      readonly key: string | null;
    }
    interface ElementChildrenAttribute {
      children: {};
    }
    interface IntrinsicAttributes {
      key?: string | number;
    }
    /** HTML/SVG elements: class names and children checked, the rest open. */
    interface IntrinsicElements {
      [tag: string]: {
        className?: string;
        children?: import("@wordpress/element").ReactNode;
        [attribute: string]: unknown;
      };
    }
  }
  export function jsx(
    type: unknown,
    props: unknown,
    key?: unknown,
  ): JSX.Element;
  export const jsxs: typeof jsx;
  export function Fragment(props: {
    children?: import("@wordpress/element").ReactNode;
  }): JSX.Element;
}

declare module "@wordpress/element" {
  import type { JSX } from "react/jsx-runtime";

  export type ReactNode =
    | JSX.Element
    | string
    | number
    | boolean
    | null
    | undefined
    | readonly ReactNode[];
  export type ComponentType<P = {}> = (props: P) => JSX.Element | null;
  export type WithChildren<P = {}> = P & { children?: ReactNode };
  export const Fragment: (props: WithChildren) => JSX.Element;
}

declare module "@wordpress/i18n" {
  export function __(text: string, domain?: string): string;
  export function _x(text: string, context: string, domain?: string): string;
  export function sprintf(format: string, ...args: (string | number)[]): string;
}

declare module "@wordpress/hooks" {
  export function addFilter(
    hookName: string,
    namespace: string,
    // Filters receive and return whatever the hook carries.
    callback: (value: any, ...args: any[]) => unknown,
    priority?: number,
  ): void;
}

declare module "@wordpress/compose" {
  import type { ComponentType } from "@wordpress/element";

  export function createHigherOrderComponent<In, Out = In>(
    mapComponent: (Inner: ComponentType<In>) => ComponentType<Out>,
    name: string,
  ): (Inner: ComponentType<In>) => ComponentType<Out>;
}

declare module "@wordpress/blocks" {
  import type { ComponentType } from "@wordpress/element";

  export type Attributes = Record<string, unknown>;

  export interface BlockInstance<A extends object = Attributes> {
    readonly clientId: string;
    readonly name: string;
    readonly attributes: A;
    readonly innerBlocks: BlockInstance[];
  }

  /** The props core passes to a block's edit component. */
  export interface BlockEditProps<A extends object> {
    readonly name: string;
    readonly clientId: string;
    readonly attributes: A;
    readonly isSelected: boolean;
    readonly context: Record<string, unknown>;
    setAttributes: (next: Partial<A>) => void;
  }

  /** One attribute definition from block.json, plus the theme's markers. */
  export interface AttributeDefinition {
    type?: string | string[];
    default?: unknown;
    label?: string;
    /** BlocksCore::CONTROL_MEDIA / CONTROL_TERM. */
    control?: string;
    taxonomy?: string;
    parentOnly?: boolean;
  }

  export interface BlockType {
    readonly name: string;
    readonly attributes: Record<string, AttributeDefinition | undefined>;
  }

  export interface BlockTransformFrom {
    type: "block";
    blocks: string[];
    transform(
      attributes: Attributes,
      innerBlocks: BlockInstance[],
    ): BlockInstance;
    isMatch?(attributes: Attributes): boolean;
  }

  /**
   * The client half of a block whose metadata block.json already registered
   * server-side: only what needs JavaScript.
   */
  export interface BlockSettings<A extends object> {
    edit: ComponentType<BlockEditProps<A>>;
    save: ComponentType<{ attributes: A }>;
    transforms?: { from?: BlockTransformFrom[] };
  }

  export function registerBlockType<A extends object>(
    name: string,
    settings: BlockSettings<A>,
  ): BlockType | undefined;
  export function getBlockType(name: string): BlockType | undefined;
  export function createBlock(
    name: string,
    attributes?: Attributes,
    innerBlocks?: BlockInstance[],
  ): BlockInstance;
  export function rawHandler(options: { HTML: string }): BlockInstance[];
}

declare module "@wordpress/data" {
  /** The core-data selectors the editor scripts call. */
  export interface CoreSelectors {
    getMedia(id: number): import("@wordpress/core-data").Attachment | undefined;
  }
  export type Select = (
    store: "core" | typeof import("@wordpress/core-data").store,
  ) => CoreSelectors;

  export function useSelect<T>(
    mapSelect: (select: Select) => T,
    deps: readonly unknown[],
  ): T;
}

declare module "@wordpress/core-data" {
  /**
   * The "core" store descriptor. Importing it is what makes the bundle depend
   * on the wp-core-data handle, which registers the store getMedia() reads.
   */
  export const store: { readonly name: "core" };

  interface ImageSize {
    source_url: string;
    width: number;
    height: number;
  }

  /** A REST attachment record, as getMedia() resolves it. */
  export interface Attachment {
    id: number;
    source_url: string;
    alt_text: string;
    media_details?: { sizes?: Partial<Record<string, ImageSize>> };
  }
}

declare module "@wordpress/block-editor" {
  import type { JSX } from "react/jsx-runtime";
  import type {
    ComponentType,
    ReactNode,
    WithChildren,
  } from "@wordpress/element";

  type Props = Record<string, unknown>;
  type Component<P = {}> = (props: P) => JSX.Element | null;

  export type TemplateEntry =
    | readonly [name: string]
    | readonly [name: string, attributes: Props]
    | readonly [name: string, attributes: Props, innerBlocks: Template];
  export type Template = readonly TemplateEntry[];

  export interface InnerBlocksOptions {
    allowedBlocks?: readonly string[];
    template?: Template;
    templateLock?: false | "all" | "insert" | "contentOnly";
    renderAppender?: ComponentType | false;
    orientation?: "vertical" | "horizontal";
  }

  export function useBlockProps(props?: Props): Props;
  export function useInnerBlocksProps(
    props?: Props,
    options?: InnerBlocksOptions,
  ): Props;

  export const InnerBlocks: Component<InnerBlocksOptions> & {
    Content: Component;
    ButtonBlockAppender: Component;
    DefaultBlockAppender: Component;
  };

  export const InspectorControls: Component<
    WithChildren<{ group?: "settings" | "styles" | "advanced" }>
  >;

  export const RichText: Component<{
    tagName: string;
    value: string;
    onChange: (value: string) => void;
    className?: string;
    placeholder?: string;
    allowedFormats?: readonly string[];
    disableLineBreaks?: boolean;
    withoutInteractiveFormatting?: boolean;
    identifier?: string;
  }>;

  export interface MediaItem {
    id: number;
    url?: string;
    alt?: string;
  }

  export const MediaPlaceholder: Component<{
    onSelect: (media: MediaItem) => void;
    className?: string;
    icon?: string | JSX.Element;
    labels?: { title?: string; instructions?: string };
    accept?: string;
    allowedTypes?: readonly string[];
    multiple?: boolean;
    value?: { id?: number; src?: string };
    disableMediaButtons?: boolean;
    children?: ReactNode;
  }>;

  export const MediaUpload: Component<{
    onSelect: (media: MediaItem) => void;
    render: (props: { open: () => void }) => JSX.Element | null;
    title?: string;
    allowedTypes?: readonly string[];
    value?: number;
  }>;

  export const MediaUploadCheck: Component<
    WithChildren<{ fallback?: ReactNode }>
  >;
}

declare module "@wordpress/components" {
  import type { JSX } from "react/jsx-runtime";
  import type { ReactNode, WithChildren } from "@wordpress/element";

  type Component<P = {}> = (props: P) => JSX.Element | null;

  /** Opt-ins to the current control styles (deprecated defaults otherwise). */
  interface Next {
    __nextHasNoMarginBottom?: boolean;
    __next40pxDefaultSize?: boolean;
  }

  export const PanelBody: Component<
    WithChildren<{ title?: string; initialOpen?: boolean }>
  >;

  export const ToggleControl: Component<
    Next & {
      label: string;
      checked: boolean;
      onChange: (value: boolean) => void;
      help?: ReactNode;
    }
  >;

  export const TextControl: Component<
    Next & {
      label: string;
      value: string | number;
      onChange: (value: string) => void;
      help?: ReactNode;
      type?: string;
      placeholder?: string;
    }
  >;

  export const SelectControl: Component<
    Next & {
      label: string;
      value: string | number;
      options: readonly { label: string; value: string | number }[];
      onChange: (value: string) => void;
      help?: ReactNode;
    }
  >;

  export const BaseControl: Component<
    WithChildren<Next & { label?: string; help?: ReactNode; id?: string }>
  > & {
    VisualLabel: Component<WithChildren>;
  };

  export const Button: Component<
    WithChildren<{
      variant?: "primary" | "secondary" | "tertiary" | "link";
      size?: "default" | "compact" | "small";
      isDestructive?: boolean;
      onClick?: () => void;
    }>
  >;

  export const Flex: Component<
    WithChildren<{
      justify?: string;
      align?: string;
      gap?: number;
      direction?: string;
    }>
  >;

  export const FlexItem: Component<WithChildren>;
}

/** Inline data BlocksCore::enqueueEditorAssets() prints before the helper. */
interface StarwishxBlockEditor {
  mediaControl?: string;
  termControl?: string;
  spriteUrl?: string;
  /** Keyed "{taxonomy}|parents" or "{taxonomy}|all" (termOptionsKey()). */
  terms?: Record<string, { id: number; name: string; slug: string }[]>;
  i18n?: Partial<
    Record<
      | "panelTitle"
      | "select"
      | "replace"
      | "remove"
      | "noPermission"
      | "termsPanelTitle"
      | "selectTerm"
      | "noTerms",
      string
    >
  >;
}

interface Window {
  starwishxBlockEditor?: StarwishxBlockEditor;
}
