/**
 * Chat Store - Interactivity API
 *
 * The notification feed in the Launchpad (Panels/ChatPanel.php) and the
 * unread badge on its tab. On that page only: the badge on the other pages'
 * header is plain HTML.
 *
 * `unreadCount` and `config` are hydrated by ChatCore::enqueueAssets(). They
 * have no client default - store() merges client state over the server's, so
 * a default would replace it. The feed is in the Launchpad's store
 * (state.panels.chat).
 *
 * The logic is in chat/ (tests/ts imports that, not this file).
 *
 * File: inc/chat/Assets/chat-store.ts
 */
import { store } from "@wordpress/interactivity";
import { extendState } from "../../shared/Assets/store-utils.ts";
import { chatActions } from "./chat/actions.ts";
import { chatGetters } from "./chat/getters.ts";
import type { ChatClientState, ChatStore } from "./types.ts";

const clientState: ChatClientState = {
  isRefreshing: false,
  isLoadingMore: false,
};

store<ChatStore>("chat", {
  state: extendState(clientState, chatGetters),
  actions: chatActions,
});
