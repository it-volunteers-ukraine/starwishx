/**
 * Tour Store — Typed store accessors
 *
 * store(namespace) with no store part returns the store already registered
 * under that namespace; these give it its type, so no file calls an untyped
 * store("tour") or store("launchpad").
 *
 * File: inc/tour/Assets/stores.ts
 */
import { store } from "@wordpress/interactivity";
// Types only: the tours drive the Launchpad (panels, views, profile edit
// mode), and its own types keep this side in step with it.
import type { LaunchpadStore } from "../../launchpad/Assets/types.ts";
import type { TourStore } from "./types.ts";

export const tourStore = () => store<TourStore>("tour");

export const launchpadStore = () => store<LaunchpadStore>("launchpad");
