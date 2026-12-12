/**
 * Projects Store — Main Entry
 * Namespace: starwishx/projects
 *
 * The single project page: its tabs and the hearts on the opportunity
 * cards. templates/single-project.php hydrates the state (StateAggregator);
 * the client adds only the getters.
 *
 * The logic is in tabs/ (tests/ts imports those, not this file).
 *
 * File: inc/projects/Assets/projects-store.ts
 */
import { store } from "@wordpress/interactivity";
import "../../shared/Assets/popup-store.js";
import { extendState } from "../../shared/Assets/store-utils.ts";
import { tabActions } from "./tabs/actions.ts";
import { tabGetters } from "./tabs/getters.ts";
import type { ProjectsStore } from "./types.ts";

store<ProjectsStore>("starwishx/projects", {
  state: extendState({}, tabGetters),
  actions: tabActions,
});
