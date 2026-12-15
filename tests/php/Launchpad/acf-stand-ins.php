<?php

/**
 * ACF's functions, as far as the Launchpad's services call them: the test run
 * has no ACF. Values are plain post and user meta, stored through the same
 * WordPress functions ACF uses, so a level of slashes is stripped as it is
 * by the real one.
 *
 * They live in the Launchpad's namespaces, where its unqualified calls find
 * them first. A global get_field() would switch on the `function_exists()`
 * branches of every other module.
 *
 * File: tests/php/Launchpad/acf-stand-ins.php
 */

declare(strict_types=1);

namespace Launchpad\Services {
    /**
     * @param int|string $id A post's id, or "user_{id}".
     * @return array{string, int} The meta type and the object's id.
     */
    function acf_stand_in_object(int|string $id): array
    {
        return is_string($id) && str_starts_with($id, 'user_')
            ? ['user', (int) substr($id, strlen('user_'))]
            : ['post', (int) $id];
    }

    function get_field(string $name, int|string $id): mixed
    {
        [$type, $objectId] = acf_stand_in_object($id);
        return metadata_exists($type, $objectId, $name) ? get_metadata($type, $objectId, $name, true) : null;
    }

    function update_field(string $name, mixed $value, int|string $id): bool
    {
        [$type, $objectId] = acf_stand_in_object($id);
        return (bool) update_metadata($type, $objectId, $name, $value);
    }
}

namespace Launchpad\Panels {
    /** @return list<array<string, mixed>> No field group: the panel's own labels. */
    function acf_get_fields(string $group): array
    {
        return [];
    }
}
