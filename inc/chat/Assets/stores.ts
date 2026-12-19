/**
 * Chat Store - Typed store accessors
 *
 * store(namespace) with no store part returns the registered store; these
 * give it its type. The feed itself is a Launchpad panel's state, loaded by
 * the Launchpad like any other panel's.
 *
 * File: inc/chat/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
import type { Lazy, LoadedPanel } from "../../launchpad/Assets/types.ts";
import type { ActivityFeed, ChatStore } from "./types.ts";

/** The part of the Launchpad's store the chat uses. */
interface LaunchpadStore {
  // Absent outside the Launchpad: the header badge is on every page.
  state: { panels?: { chat?: Lazy<ActivityFeed> } };
}

export const chatStore = () => store<ChatStore>("chat");

/** The chat panel's state once loaded, else undefined. */
export function chatPanel(): LoadedPanel<ActivityFeed> | undefined {
  const panel = store<LaunchpadStore>("launchpad").state.panels?.chat;
  return panel?._loaded ? panel : undefined;
}
