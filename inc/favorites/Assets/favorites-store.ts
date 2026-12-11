/**
 * Favorites Domain Store
 * Namespace: favorites
 *
 * The user's favorites and the one action that changes them. The hearts
 * belong to other stores (listing, projects, single opportunity), which
 * check for a guest and then call toggle(); only the Launchpad's Remove
 * button calls it from the markup.
 *
 * No state is declared here: FavoritesCore hydrates it for logged-in users,
 * and store() merges client state over the server's, so a default
 * `myFavoriteIds: []` would wipe their favorites. Guests have none: read it
 * as `state.myFavoriteIds ?? []`.
 *
 * The action is in favorites/actions.ts (tests/ts imports that, not this
 * file).
 *
 * File: inc/favorites/Assets/favorites-store.ts
 */
import { store } from "@wordpress/interactivity";
import type { FavoritesStore } from "../../shared/Assets/stores.ts";
import { favoritesActions } from "./favorites/actions.ts";

store<FavoritesStore>("favorites", { actions: favoritesActions });
