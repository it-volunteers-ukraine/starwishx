/**
 * Single Opportunity Frontend Store
 * Namespace: starwishx/opportunities
 *
 * Handles auth guard + delegates favorites to the independent favorites store.
 * Markup: template-parts/control-favorites.php. The action is in
 * single-opportunity/actions.ts (tests/ts imports that, not this file).
 *
 * File: inc/launchpad/Assets/single-opportunity-store.ts
 */
import { store } from "@wordpress/interactivity";
import "../../shared/Assets/popup-store.ts";
import "../../shared/Assets/collapsible-store.ts";
import {
  singleOpportunityActions,
  type SingleOpportunityStore,
} from "./single-opportunity/actions.ts";

store<SingleOpportunityStore>("starwishx/opportunities", {
  // No state defaults here — isFavorite, isUserLoggedIn, canFavorite are
  // hydrated by the server via wp_interactivity_state(). Defining them
  // would overwrite the server values with empty defaults.
  actions: singleOpportunityActions,
});
