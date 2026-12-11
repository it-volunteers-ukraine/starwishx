/**
 * Projects Store — Typed store accessors
 *
 * store(namespace) with no store part returns the registered store; this
 * gives it its type, so no file calls an untyped store().
 *
 * File: inc/projects/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
import type { ProjectsStore } from "./types.ts";

// The other modules' stores the project page uses.
export { favoritesStore, popupStore } from "../../shared/Assets/stores.ts";

export const projectsStore = () => store<ProjectsStore>("starwishx/projects");
