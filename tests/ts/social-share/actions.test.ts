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
/** A click on `target`, or the focus arriving there. */
const goTo = (target: object) =>
  shareActions.closeFromOutside({ target } as unknown as FocusEvent);

beforeEach(() => {
  // As template-parts/social-share.php writes it.
  ctx = { isOpen: false, statusText: "", shareUrl: URL };
  fake.context = ctx;
  const state: SocialShareState = {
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

  it("closes on a click or the focus outside, not inside", () => {
    ctx.isOpen = true;
    goTo(inside);
    expect(ctx.isOpen).toBe(true);
    goTo({});
    expect(ctx.isOpen).toBe(false);
  });

  it("closes after a network link, with the status and its timer", async () => {
    ctx.isOpen = true;
    await shareActions.copyLink();
    shareActions.closeOnLink();
    expect(ctx).toMatchObject({ isOpen: false, statusText: "" });
    expect(vi.getTimerCount()).toBe(0);
  });
});

describe("copyLink", () => {
  /** The page for the fallback: what it selects and then removes. */
  const stubPage = () => {
    const holder = { style: {}, remove: vi.fn<() => void>() };
    const selection = {
      selectAllChildren: vi.fn<(node: object) => void>(),
      removeAllRanges: vi.fn<() => void>(),
    };
    vi.stubGlobal("getSelection", () => selection);
    vi.stubGlobal("document", {
      body: { append: vi.fn<() => void>() },
      createElement: () => holder,
      execCommand,
    });
    return { holder, selection };
  };

  it("copies the link and clears the status after the timeout", async () => {
    await shareActions.copyLink();
    expect(writeText).toHaveBeenCalledExactlyOnceWith(URL);
    expect(ctx.statusText).toBe("Copied");
    vi.advanceTimersByTime(2500);
    expect(ctx.statusText).toBe("");
  });

  it("restarts the timer on a second copy", async () => {
    await shareActions.copyLink();
    vi.advanceTimersByTime(2000);
    await shareActions.copyLink();
    vi.advanceTimersByTime(2000);
    expect(ctx.statusText).toBe("Copied");
    vi.advanceTimersByTime(500);
    expect(ctx.statusText).toBe("");
  });

  it("copies from the page without HTTPS and cleans up", async () => {
    vi.stubGlobal("window", { isSecureContext: false });
    const { holder, selection } = stubPage();
    await shareActions.copyLink();
    expect(writeText).not.toHaveBeenCalled();
    expect(holder).toMatchObject({ textContent: URL });
    expect(selection.selectAllChildren).toHaveBeenCalledWith(holder);
    expect(execCommand).toHaveBeenCalledExactlyOnceWith("copy");
    expect(selection.removeAllRanges).toHaveBeenCalledOnce();
    expect(holder.remove).toHaveBeenCalledOnce();
    expect(ctx.statusText).toBe("Copied");
  });

  it("says so when both ways fail", async () => {
    writeText.mockRejectedValue(new Error("denied"));
    execCommand.mockReturnValue(false);
    stubPage();
    await shareActions.copyLink();
    expect(ctx.statusText).toBe("Failed");
  });
});
