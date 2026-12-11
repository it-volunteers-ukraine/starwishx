<?php
// File: inc/launchpad/Panels/FavoritesPanel.php
declare(strict_types=1);

namespace Launchpad\Panels;

use Favorites\Services\FavoritesService;

final class FavoritesPanel extends AbstractPanel
{
    /** Favorites per page: the first page here, the next ones in favorites/actions.ts. */
    public const int PER_PAGE = 20;

    public function __construct(private readonly FavoritesService $service) {}

    #[\Override]
    public function getId(): string
    {
        return 'favorites';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Favorites', 'starwishx');
    }

    #[\Override]
    public function getIcon(): string
    {
        return 'icon-heart';
    }

    #[\Override]
    public function getInitialState(?int $userId = null): array
    {
        $userId    = (int) $userId;
        $favorites = $this->service->getUserFavorites($userId, self::PER_PAGE, 0);
        $total     = $this->service->countUserFavorites($userId);

        return [
            'items'       => $favorites,
            'total'       => $total,
            'page'        => 1,
            'perPage'     => self::PER_PAGE,
            'totalPages'  => (int) ceil($total / self::PER_PAGE),
            'hasMore'     => $total > self::PER_PAGE,
            // The status region, which tells a screen reader that Remove worked.
            'notice'      => '',
            'messages'    => [
                /* translators: %s: title of the post removed from favorites */
                'removed'      => __('%s removed from favorites.', 'starwishx'),
                /* translators: %s: title of the post that could not be removed from favorites */
                'removeFailed' => __('%s could not be removed from favorites. Please try again.', 'starwishx'),
            ],
        ];
    }

    #[\Override]
    public function render(): string
    {
        $this->startBuffer();
?>
        <!-- Outer wrapper uses main launchpad store -->
        <div class="launchpad-panel launchpad-panel--favorites" data-wp-interactive="launchpad">
            <?php // tabindex -1: where focus goes when the last card is removed (favorites/focus.ts). ?>
            <h2 class="panel-title" tabindex="-1"><?php esc_html_e('Favorites', 'starwishx'); ?></h2>
            <p class="screen-reader-text" role="status" data-wp-text="<?= $this->statePath('notice') ?>"></p>
            <div
                class="launchpad-alert launchpad-alert--error"
                role="alert"
                data-wp-bind--hidden="!<?= $this->statePath('error') ?>"
                data-wp-text="<?= $this->statePath('error') ?>"></div>
            <div
                class="launchpad-loading"
                data-wp-bind--hidden="!<?= $this->statePath('isLoading') ?>">
                <span class="spinner is-active"></span>
                <?php esc_html_e('Loading...', 'starwishx'); ?>
            </div>
            <div
                class="favorites-empty"
                data-wp-bind--hidden="state.shouldHideFavoritesEmpty">
                <?= sw_svg('icon-heart', 24); ?>
                <p><?php esc_html_e('No favorites yet.', 'starwishx'); ?></p>
            </div>
            <?php
            // A list of cards: screen readers announce how many, and each
            // card is reached by its heading. The image repeats the title's
            // link, so it is skipped by Tab and screen readers; View and
            // Remove name the card for those who hear them out of context.
            // Remove moves focus to a neighbour before its card hides.
            ?>
            <ul class="favorites-grid" data-wp-bind--aria-busy="<?= $this->statePath('isLoading') ?>">
                <template data-wp-each--item="<?= $this->statePath('items') ?>">
                    <?php // Shown while favorited: Remove takes the ID out of myFavoriteIds, hiding the card.
                    ?>
                    <li data-wp-bind--hidden="!state.isCurrentItemFavorite">
                        <article class="favorite-card">
                            <div class="favorite-card__figure">
                                <a data-wp-bind--href="context.item.url" target="_blank" tabindex="-1" aria-hidden="true">
                                    <img
                                        class="favorite-card__image"
                                        data-wp-bind--src="context.item.thumbnail"
                                        alt=""
                                        data-wp-bind--hidden="!context.item.thumbnail" />
                                    <span class="favorite-card__placeholder" data-wp-bind--hidden="context.item.thumbnail">
                                        <?= sw_svg('icon-heart', 24); ?>
                                    </span>
                                </a>
                            </div>
                            <div class="favorite-content">
                                <h3 class="favorite-title">
                                    <a data-wp-bind--href="context.item.url" target="_blank" data-wp-text="context.item.title"></a>
                                </h3>
                                <div class="favorite-meta">
                                    <span class="favorite-type"
                                        data-wp-bind--data-post-type="context.item.postType"
                                        data-wp-text="context.item.postTypeLabel"></span>
                                </div>
                                <p class="favorite-excerpt"
                                    data-wp-text="context.item.excerpt"
                                    data-wp-bind--hidden="!context.item.excerpt"></p>
                            </div>
                            <div class="favorite-actions">
                                <a class="btn-secondary__small" data-wp-bind--href="context.item.url" target="_blank">
                                    <?php esc_html_e('View', 'starwishx'); ?>
                                    <span class="screen-reader-text" data-wp-text="context.item.title"></span>
                                </a>
                                <button
                                    type="button"
                                    class="btn-secondary__small button-link-delete favorite-card__remove"
                                    data-wp-class--is-active="state.isCurrentItemFavorite"
                                    data-wp-on--click="actions.favorites.remove">
                                    <?php esc_html_e('Remove', 'starwishx'); ?>
                                    <span class="screen-reader-text" data-wp-text="context.item.title"></span>
                                </button>
                            </div>
                        </article>
                    </li>
                </template>
            </ul>
            <div
                class="favorites-pagination"
                data-wp-bind--hidden="!<?= $this->statePath('hasMore') ?>">
                <button
                    type="button"
                    class="button"
                    data-wp-on--click="actions.favorites.loadMore"
                    data-wp-bind--disabled="<?= $this->statePath('isLoading') ?>">
                    <?php esc_html_e('Load More', 'starwishx'); ?>
                </button>
            </div>
        </div>
<?php
        return $this->endBuffer();
    }
}
