/**
 * Projects Store — Types
 *
 * The PHP side of each type is named on it.
 *
 * File: inc/projects/Assets/types.ts
 */
import type { SyncAwareAction } from "../../shared/Assets/store-utils.ts";

/** The tabs, as the buttons' data-tab names them (templates/single-project.php). */
export const TABS = ["about", "opportunities", "ngos"] as const;

export type Tab = (typeof TABS)[number];

/** A related post's card: ProjectsService::fetchCompactCards(). */
export interface ProjectCard {
  id: number;
  title: string;
  url: string;
  excerpt: string;
  /** "" without a thumbnail. */
  thumbnail: string;
  date: string;
  isFavorite: boolean;
  /** SCF fields only NGOs have. */
  ngoEmail?: string | null;
  ngoSite?: string | null;
}

/**
 * What PHP hydrates: StateAggregator::aggregate(). None of it has a client
 * default - store() merges client state over the server's, so a default
 * would replace it.
 */
export interface ProjectsServerState {
  activeTab: Tab;
  isUserLoggedIn: boolean;
  opportunities: ProjectCard[];
  ngos: ProjectCard[];
  counts: { opportunities: number; ngos: number };
}

export interface ProjectsGetters {
  readonly isAboutActive: boolean;
  readonly isOpportunitiesActive: boolean;
  readonly isNgosActive: boolean;
  readonly opportunitiesCount: number;
  readonly ngosCount: number;
  /** Is the card in context a favorite? */
  readonly isFavorited: boolean;
}

export type ProjectsState = ProjectsServerState & ProjectsGetters;

export interface ProjectsActions {
  switchTab(): void;
  toggleFavorite: SyncAwareAction;
}

export interface ProjectsStore {
  state: ProjectsState;
  actions: ProjectsActions;
}

/** Inside the cards' loop (data-wp-each--item). */
export interface CardContext {
  item: ProjectCard;
}
