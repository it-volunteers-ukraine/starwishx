/**
 * The little DOM the stores touch, for Vitest's node environment: elements
 * the stores narrow with `instanceof`, and window.location / history.
 * No jsdom - nothing here renders.
 *
 * File: tests/ts/support/dom.ts
 */
import { vi } from "vite-plus/test";

class FakeElement {
  readonly dataset: Record<string, string | undefined> = {};
  focus(): void {}
}

class FakeInputElement extends FakeElement {
  name = "";
  value = "";
  checked = false;
  required = false;
}

class FakeTextAreaElement extends FakeElement {
  name = "";
  value = "";
  required = false;
}

type FakeControl = FakeInputElement | FakeTextAreaElement;

/**
 * A form holding the controls append()ed to it. querySelector(All) knows
 * the two selectors the stores use: `[required]` and `[name="..."]`.
 */
class FakeFormElement extends FakeElement {
  readonly #controls: FakeControl[] = [];

  append(...controls: FakeControl[]): void {
    this.#controls.push(...controls);
  }

  querySelectorAll(selector: string): FakeControl[] {
    const name = /^\[name="([^"]+)"\]$/.exec(selector)?.[1];
    return this.#controls.filter((control) =>
      selector === "[required]" ? control.required : control.name === name,
    );
  }

  querySelector(selector: string): FakeControl | null {
    return this.querySelectorAll(selector)[0] ?? null;
  }

  reset(): void {
    for (const control of this.#controls) control.value = "";
  }
}

class FakeAnchorElement extends FakeElement {
  href = "";
}

export const location = {
  href: "https://site.test/gateway/",
  get origin(): string {
    return new URL(this.href).origin;
  },
  reload: vi.fn<() => void>(),
};

export const history = {
  state: null as unknown,
  pushState(state: unknown, _title: string, url?: string | URL | null): void {
    history.state = state;
    if (url != null) location.href = new URL(url, location.href).href;
  },
  replaceState(
    state: unknown,
    _title: string,
    url?: string | URL | null,
  ): void {
    history.pushState(state, _title, url);
  },
};

export function installDom(): void {
  for (const [name, value] of Object.entries({
    HTMLElement: FakeElement,
    HTMLInputElement: FakeInputElement,
    HTMLTextAreaElement: FakeTextAreaElement,
    HTMLFormElement: FakeFormElement,
    HTMLAnchorElement: FakeAnchorElement,
    window: { location, history },
  })) {
    Object.defineProperty(globalThis, name, { value, configurable: true });
  }
}

/** Start each test at `href`, with a fresh history entry from core. */
export function resetDom(href = "https://site.test/gateway/"): void {
  location.href = href;
  location.reload.mockClear();
  history.state = { wpInteractivityId: "core-entry" };
}
