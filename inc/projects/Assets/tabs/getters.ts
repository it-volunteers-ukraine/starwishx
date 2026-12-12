/**
 * Projects Store — Tab Getters
 *
 * Computed properties for the tabs and their cards.
 * 'this' refers to the state proxy (ThisType below).
 *
 * File: inc/projects/Assets/tabs/getters.ts
 */
import { getContext } from "@wordpress/interactivity";
import type { CardContext, ProjectsGetters, ProjectsState } from "../types.ts";

export const tabGetters: ProjectsGetters & ThisType<ProjectsState> = {
  get isAboutActive() {
    return this.activeTab === "about";
  },

  get isOpportunitiesActive() {
    return this.activeTab === "opportunities";
  },

  get isNgosActive() {
    return this.activeTab === "ngos";
  },

  get opportunitiesCount() {
    return this.counts.opportunities;
  },

  get ngosCount() {
    return this.counts.ngos;
  },

  /**
   * Per-card favorite state.
   *
   * Uses ONLY the local context property (item.isFavorite) — no cross-store
   * reactive dependencies. The toggleFavorite action flips this property
   * optimistically, keeping each card an independent reactive island
   * within the data-wp-each loop.
   */
  get isFavorited() {
    const { item } = getContext<Partial<CardContext>>();
    if (!item?.id) return false;
    return !!item.isFavorite;
  },
};
