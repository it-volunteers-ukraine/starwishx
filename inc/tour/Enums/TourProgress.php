<?php
// File: inc/tour/Enums/TourProgress.php

declare(strict_types=1);

namespace Tour\Enums;

/**
 * The two per-user lists of finished tours, stored as user meta (the value
 * is the meta key): tours the user completed, and tours they skipped.
 *
 * Read by TourCore::buildScenarioData() (the `completed` / `dismissed` flags
 * the store is hydrated with), written by TourController.
 */
enum TourProgress: string
{
    case COMPLETED = 'sw_completed_tours';
    case DISMISSED = 'sw_dismissed_tours';

    /**
     * Defense in depth: TourController only accepts registered tour ids, so
     * the lists stay short; the cap still bounds them if scenarios churn.
     */
    private const int MAX_STORED = 100;

    /**
     * The user's tour ids, oldest first. Anything that isn't a list of
     * strings (corrupted meta, a legacy scalar) reads as empty.
     *
     * @return list<string>
     */
    public function read(int $userId): array
    {
        $ids = get_user_meta($userId, $this->value, true);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    /**
     * Add a tour id, keeping the newest MAX_STORED. A stored id is left in
     * place, with no write.
     *
     * @return list<string> The list as stored.
     */
    public function add(int $userId, string $tourId): array
    {
        $ids = $this->read($userId);
        if (in_array($tourId, $ids, true)) {
            return $ids;
        }

        $ids = [...$ids, $tourId]
            |> (static fn(array $ids): array => array_slice($ids, -self::MAX_STORED))
            |> array_values(...);
        update_user_meta($userId, $this->value, $ids);

        return $ids;
    }

    /**
     * Remove a tour id (a retake starts from scratch).
     *
     * @return list<string> The list as stored.
     */
    public function remove(int $userId, string $tourId): array
    {
        $ids = $this->read($userId)
            |> (static fn(array $ids): array => array_filter($ids, static fn(string $id): bool => $id !== $tourId))
            |> array_values(...);
        update_user_meta($userId, $this->value, $ids);

        return $ids;
    }
}
