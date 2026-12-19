/**
 * The Share popover: opening and closing it, and copying the page's link
 * with a status text that clears itself.
 *
 * File: tests/ts/social-share/actions.test.ts
 */
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { shareActions } from "../../../inc/social-share/Assets/share/actions.ts";
import type {
  ShareContext,
  SocialShareState,
} from "../../../inc/social-share/Assets/stores.ts";
import { fake } from "../support/interactivity.ts";

const URL = "https://site.test/opportunity/one/";

let ctx: ShareContext;
const focus = vi.fn<() => void>();
const writeText = vi.fn<(text: string) => Promise<void>>();
const execCommand = vi.fn<(command: string) => boolean>();
const inside = {};

const press = (key: string) =>
  shareActions.handleKeydown({ key } as KeyboardEvent);
const clickOn = (target: object) =>
  shareActions.handleOutsideClick({ target } as unknown as MouseEvent);

beforeEach(() => {
  ctx = {
    isOpen: false,
    showStatus: false,
    statusText: "",
    shareUrl: URL,
    _timeoutId: null,
  };
  fake.context = ctx;
  const state: SocialShareState = {
    config: { statusTimeoutMs: 2500 },
    i18n: { copiedLabel: "Copied", copyFailed: "Failed" },
  };
  fake.stores.set("social-share", state);
  fake.ref = {
    contains: (node: object) => node === inside,
    querySelector: () => ({ focus }),
  } as unknown as HTMLElement;

  focus.mockReset();
  writeText.mockReset().mockResolvedValue();
  execCommand.mockReset().mockReturnValue(true);
  vi.stubGlobal("window", { isSecureContext: true });
  vi.stubGlobal("navigator", { clipboard: { writeText } });
  vi.useFakeTimers();
});

describe("opening and closing", () => {
  it("toggles from the button", () => {
    shareActions.toggle();
    expect(ctx.isOpen).toBe(true);
    shareActions.toggle();
    expect(ctx.isOpen).toBe(false);
  });

  it("closes on Escape and returns focus to the button", () => {
    ctx.isOpen = true;
    press("Enter");
    expect(ctx.isOpen).toBe(true);
    press("Escape");
    expect(ctx.isOpen).toBe(false);
    expect(focus).toHaveBeenCalledOnce();
  });

  it("leaves focus alone on Escape when closed", () => {
    press("Escape");
    expect(focus).not.toHaveBeenCalled();
  });

  it("closes on a click outside, not inside", () => {
    ctx.isOpen = true;
    clickOn(inside);
    expect(ctx.isOpen).toBe(true);
    clickOn({});
    expect(ctx.isOpen).toBe(false);
  });

  it("closes after a network link, with the status and its timer", async () => {
    ctx.isOpen = true;
    await shareActions.copyLink();
    shareActions.closeOnLink();
    expect(ctx).toMatchObject({
      isOpen: false,
      showStatus: false,
      statusText: "",
    });
    expect(vi.getTimerCount()).toBe(0);
  });
});

describe("copyLink", () => {
  /** The page for the hidden-field fallback. */
  const stubDocument = () => {
    const active = Object.assign(new HTMLElement(), { focus });
    const field = {
      style: {},
      select: vi.fn<() => void>(),
      remove: vi.fn<() => void>(),
    };
    vi.stubGlobal("document", {
      activeElement: active,
      body: { append: vi.fn<() => void>() },
      createElement: () => field,
      execCommand,
    });
    return field;
  };

  it("copies the link and clears the status after the timeout", async () => {
    await shareActions.copyLink();
    expect(writeText).toHaveBeenCalledExactlyOnceWith(URL);
    expect(ctx).toMatchObject({ showStatus: true, statusText: "Copied" });

    vi.advanceTimersByTime(2500);
    expect(ctx).toMatchObject({
      showStatus: false,
      statusText: "",
      _timeoutId: null,
    });
  });

  it("restarts the timer on a second copy", async () => {
    await shareActions.copyLink();
    vi.advanceTimersByTime(2000);
    await shareActions.copyLink();
    vi.advanceTimersByTime(2000);
    expect(ctx.showStatus).toBe(true);
    vi.advanceTimersByTime(500);
    expect(ctx.showStatus).toBe(false);
  });

  it("copies from a field without HTTPS and gives focus back", async () => {
    vi.stubGlobal("window", { isSecureContext: false });
    const field = stubDocument();
    await shareActions.copyLink();
    expect(writeText).not.toHaveBeenCalled();
    expect(field).toMatchObject({ value: URL });
    expect(field.remove).toHaveBeenCalledOnce();
    expect(focus).toHaveBeenCalledOnce();
    expect(ctx.statusText).toBe("Copied");
  });

  it("says so when both ways fail", async () => {
    writeText.mockRejectedValue(new Error("denied"));
    execCommand.mockReturnValue(false);
    stubDocument();
    await shareActions.copyLink();
    expect(ctx).toMatchObject({ showStatus: true, statusText: "Failed" });
  });
});
