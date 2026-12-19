<?php

/**
 * The Launchpad's notification feed. Its store is inc/chat/Assets; the panel's
 * own state (error, isLoading) is in the Launchpad's, like any panel's.
 *
 * File: inc/chat/Panels/ChatPanel.php
 */

declare(strict_types=1);

namespace Chat\Panels;

use Chat\Services\ActivityService;
use Launchpad\Panels\AbstractPanel;

final class ChatPanel extends AbstractPanel
{
    public function __construct(private readonly ActivityService $service) {}

    #[\Override]
    public function getId(): string
    {
        return 'chat';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Chat', 'starwishx');
    }

    #[\Override]
    public function getIcon(): string
    {
        return 'icon-email';
    }

    #[\Override]
    public function getInitialState(?int $userId = null): array
    {
        return $this->service->getActivity((int) $userId);
    }

    #[\Override]
    public function render(): string
    {
        $this->startBuffer();
?>
        <div class="launchpad-panel launchpad-panel--chat" data-wp-interactive="launchpad">

            <div class="chat-panel-header">
                <?php // tabindex -1: where focus goes when "Mark all read" hides (chat/focus.ts). ?>
                <h2 class="panel-title" tabindex="-1"><?php esc_html_e('Activity', 'starwishx'); ?></h2>
                <?php // aria-disabled, not disabled, so focus stays on the button while it loads. ?>
                <div class="chat-panel-actions" data-wp-interactive="chat">
                    <button type="button" class="btn-secondary__small"
                        data-wp-on--click="actions.markAllRead"
                        data-wp-bind--hidden="!state.hasUnread"
                        hidden>
                        <?php esc_html_e('Mark all read', 'starwishx'); ?>
                    </button>
                    <button type="button" class="btn-secondary__small"
                        data-wp-on--click="actions.refresh"
                        data-wp-bind--aria-disabled="state.isRefreshing">
                        <?php esc_html_e('Refresh', 'starwishx'); ?>
                    </button>
                </div>
            </div>

            <div class="launchpad-alert launchpad-alert--error" role="alert"
                data-wp-bind--hidden="!<?= $this->statePath('error') ?>"
                data-wp-text="<?= $this->statePath('error') ?>"></div>

            <div class="launchpad-loading" role="status"
                data-wp-bind--hidden="!<?= $this->statePath('isLoading') ?>"
                hidden>
                <span class="spinner is-active"></span>
                <?php esc_html_e('Loading...', 'starwishx'); ?>
            </div>

            <div class="chat-empty" data-wp-interactive="chat"
                data-wp-bind--hidden="!state.isEmpty"
                hidden>
                <?php sw_svg_e('icon-email', 24); ?>
                <p><?php esc_html_e('No notifications yet.', 'starwishx'); ?></p>
            </div>

            <?php // role="list" keeps it a list in Safari (list-style: none). ?>
            <ul class="chat-activity-list" role="list" data-wp-interactive="chat"
                data-wp-bind--hidden="!state.hasItems"
                hidden>
                <template data-wp-each--item="state.panelItems" data-wp-each-key="context.item.id">
                    <?php // A click anywhere marks it as read; the button is the same for a keyboard. ?>
                    <li class="activity-item"
                        data-wp-class--activity-item--unread="!context.item.isRead"
                        data-wp-on--click="actions.markItemRead">

                        <?php // The name is right next to it. ?>
                        <img class="activity-item__avatar" data-wp-bind--src="context.item.actorAvatar" alt=""
                            width="40" height="40" loading="lazy" />

                        <div class="activity-item__content">
                            <p class="activity-item__text">
                                <strong data-wp-text="context.item.actorName"></strong>
                                <span data-wp-text="context.item.action"></span>
                                <a data-wp-bind--href="context.item.postUrl"
                                    data-wp-text="context.item.postTitle"
                                    target="_blank"></a>
                            </p>
                            <p class="activity-item__excerpt"
                                data-wp-text="context.item.commentExcerpt"
                                data-wp-bind--hidden="!context.item.commentExcerpt"
                                hidden></p>
                            <time class="activity-item__time"
                                data-wp-bind--datetime="context.item.createdAt"
                                data-wp-text="state.currentItemTimeAgo"></time>
                        </div>

                        <button type="button" class="activity-item__read"
                            title="<?php esc_attr_e('Mark as read', 'starwishx'); ?>"
                            data-wp-bind--hidden="context.item.isRead"
                            hidden>
                            <span class="screen-reader-text">
                                <?php esc_html_e('Mark as read', 'starwishx'); ?>
                                <span data-wp-text="context.item.postTitle"></span>
                            </span>
                        </button>
                    </li>
                </template>
            </ul>

            <div class="chat-pagination" data-wp-interactive="chat"
                data-wp-bind--hidden="!state.hasMoreItems"
                hidden>
                <button type="button" class="btn-tertiary"
                    data-wp-on--click="actions.loadMore"
                    data-wp-bind--aria-disabled="state.isLoadingMore">
                    <?php esc_html_e('Load More', 'starwishx'); ?>
                </button>
            </div>

        </div>
<?php
        return $this->endBuffer();
    }
}
