/**
 * News / search "Load more".
 *
 * Progressive enhancement over server-rendered pagination: the numbered
 * links work without this file, and this only appends the next page in
 * place. Cards come back as rendered HTML from news/v1/posts so the
 * markup, escaping and translations stay owned by PHP.
 *
 * File: inc/news/Assets/news-store.ts
 */
import { store } from "@wordpress/interactivity";
import {
  extendState,
  historyState,
  isRecord,
} from "../../shared/Assets/store-utils.ts";

// --- Types ----------------------------------------------------------------

/** News\Api\ArchiveController::SOURCES */
type Source = "news_category" | "search";

/**
 * What PHP hydrates: NewsCore::hydrateState() (restUrl, source, i18n) and
 * template-parts/pagination.php (the rest). The store's element is rendered
 * only where pagination.php hydrates, so every key is present.
 */
interface NewsServerState {
  restUrl: string;
  source: Source;
  i18n: {
    loadMore: string;
    loading: string;
    error: string;
  };
  page: number;
  maxPages: number;
  perPage: number;
  /** The news category; "" on search. */
  slug: string;
  /** "" outside search. */
  searchTerm: string;
  /** "" = the server's default order. */
  orderby: string;
  order: string;
}

/** State only the client has. */
interface NewsClientState {
  loading: boolean;
  error: string | null;
}

interface NewsGetters {
  readonly hasMore: boolean;
  readonly buttonLabel: string;
}

type NewsState = NewsServerState & NewsClientState & NewsGetters;

interface NewsStore {
  state: NewsState;
  actions: {
    loadMore(): Promise<void>;
    dismissError(): void;
  };
}

/** GET news/v1/posts: ArchiveController::getPosts() */
interface PostsResponse {
  /** Rendered template-parts/news-card.php, one per post. */
  html: string;
  page: number;
  max_pages: number;
  found: number;
}

const isPostsResponse = (data: unknown): data is PostsResponse =>
  isRecord(data) &&
  typeof data.html === "string" &&
  typeof data.page === "number" &&
  typeof data.max_pages === "number" &&
  typeof data.found === "number";

// --- Store ----------------------------------------------------------------

// Typed NewsClientState, so no hydrated key can be declared here: store()
// merges client state over the server's, and a redeclared key resets it
// (a client `maxPages: 1` once hid the button the moment the page hydrated).
const clientState: NewsClientState = { loading: false, error: null };

const newsGetters = {
  get hasMore(): boolean {
    return this.page < this.maxPages;
  },

  get buttonLabel(): string {
    return this.loading ? this.i18n.loading : this.i18n.loadMore;
  },
} satisfies NewsGetters & ThisType<NewsState>;

const { state } = store<NewsStore>("news", {
  state: extendState(clientState, newsGetters),

  actions: {
    async loadMore(): Promise<void> {
      if (state.loading || !state.hasMore) return;

      state.loading = true;
      state.error = null;

      // URL + searchParams: restUrl is ?rest_route=… without pretty permalinks.
      const url = new URL(state.restUrl);
      url.searchParams.set("source", state.source);
      url.searchParams.set("page", String(state.page + 1));

      // Only the display contract travels over the wire — the post types
      // are decided server-side from `source`.
      const optional = {
        slug: state.slug,
        s: state.searchTerm,
        per_page: state.perPage,
        orderby: state.orderby,
        order: state.order,
      };
      for (const [key, value] of Object.entries(optional)) {
        if (value) url.searchParams.set(key, String(value));
      }

      try {
        // Public archive data: no nonce, the request is a guest's.
        const response = await fetch(url.href, { credentials: "same-origin" });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);

        const data: unknown = await response.json();
        if (!isPostsResponse(data)) {
          throw new Error(`Unexpected response from ${url.href}`);
        }

        appendCards(data.html);
        state.page = data.page;
        state.maxPages = data.max_pages;
        markPagesLoaded(data.page);
        syncUrl(data.page);
      } catch (error) {
        console.error(error);
        state.error = state.i18n.error;
      } finally {
        state.loading = false;
      }
    },

    dismissError(): void {
      state.error = null;
    },
  },
});

// --- DOM ------------------------------------------------------------------

/**
 * The results grid lives outside this store's element, so it is looked up
 * by id rather than through getElement().
 *
 * Focus moves to the first new card's title link: the cards land above the
 * button, so from the button Tab would skip them all. Focusing scrolls the
 * card into view and announces its title.
 */
function appendCards(html: string): void {
  const container = document.getElementById("sw-results");
  if (!html || !container) return;

  const firstNew = container.children.length;
  container.insertAdjacentHTML("beforeend", html);

  const link = container.children[firstNew]?.querySelector(".newcard-link");
  if (link instanceof HTMLElement) link.focus();
}

/**
 * Highlight every page number now on screen, not just the last one.
 *
 * After three clicks of "Show more" the reader is looking at pages 1-3 at
 * once, so 1, 2 and 3 all read as active. Arrows and the ellipsis carry no
 * number and are skipped.
 */
function markPagesLoaded(page: number): void {
  const nav = document.querySelector(".sw-pagination__pages");
  if (!nav) return;

  for (const link of nav.querySelectorAll(".page-numbers")) {
    const number = Number.parseInt((link.textContent ?? "").trim(), 10);
    if (!Number.isNaN(number)) {
      link.classList.toggle("is-loaded", number <= page);
    }
  }
}

/**
 * Keep the address bar on the last loaded page so a reload, a share or a
 * back-navigation lands where the reader actually is. historyState() keeps
 * core's wpInteractivityId on the entry, or Back to it reloads the page.
 */
function syncUrl(page: number): void {
  const url = new URL(window.location.href);
  const base = url.pathname.replace(/\/page\/\d+\/?$/, "/");

  url.pathname = page > 1 ? `${base}page/${page}/` : base;

  window.history.replaceState(historyState({}), "", url);
}
