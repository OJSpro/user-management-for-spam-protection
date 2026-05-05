<?php

/**
 * @file plugins/generic/userManagementOjspro/classes/SpamUserManager.php
 *
 * @class SpamUserManager
 * @ingroup plugins_generic_userManagementOjspro
 *
 * @brief Handles bulk identification and deletion of spam user accounts.
 *
 * OJS/OMP has no native "delete user". Deletion is achieved by merging the
 * spam user into an admin account (transferring zero content since spam bots
 * have none) and then removing the old record. This is identical to the
 * built-in "Merge User" workflow in the admin UI.
 */

namespace APP\plugins\generic\userManagementOjspro\classes;

use APP\facades\Repo;
use PKP\user\Collector;

class SpamUserManager
{
    private object $plugin;
    private int $adminUserId;

    /** @param int $adminUserId The logged-in admin into whom spam users are merged */
    public function __construct(object $plugin, int $adminUserId)
    {
        $this->plugin  = $plugin;
        $this->adminUserId = $adminUserId;
    }

    /**
     * Count how many users match the given filters without deleting them.
     *
     * @param array $filters {
     *   'registeredAfter'  => string|null  e.g. '2024-01-01'
     *   'registeredBefore' => string|null  e.g. '2025-12-31'
     *   'onlyDisabled'     => bool
     *   'missingGivenName' => bool
     *   'missingFamilyName'=> bool
     *   'missingBothNames' => bool
     * }
     */
    public function countMatching(array $filters): int
    {
        if (!$this->hasActiveFilter($filters)) {
            return 0;
        }

        $users = $this->getMatchingUsers($filters);
        return count($users);
    }

    /**
     * Permanently delete all users matching the filters by merging them into
     * the admin user. Returns the number of users deleted.
     */
    public function deleteMatching(array $filters): int
    {
        if (!$this->adminUserId) {
            throw new \RuntimeException(__('plugins.generic.userManagementOjspro.error.noAdminUser'));
        }

        if (!$this->hasActiveFilter($filters)) {
            return 0;
        }

        // Allow long-running deletion without hitting PHP's default time limit
        @set_time_limit(0);

        $users = $this->getMatchingUsers($filters);
        $deleted = 0;

        foreach ($users as $user) {
            $userId = $user->getId();

            if ($userId === $this->adminUserId) {
                continue; // Safety guard: never delete the executing admin
            }

            Repo::user()->mergeUsers($userId, $this->adminUserId);
            $deleted++;
        }

        return $deleted;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Return true when at least one filter criterion is active.
     * Prevents accidentally deleting all users when no filter is selected.
     */
    private function hasActiveFilter(array $filters): bool
    {
        return !empty($filters['registeredAfter'])
            || !empty($filters['registeredBefore'])
            || !empty($filters['onlyDisabled'])
            || !empty($filters['missingGivenName'])
            || !empty($filters['missingFamilyName'])
            || !empty($filters['missingBothNames']);
    }

    /**
     * Build and run the query, then apply any in-PHP post-filters.
     * Returns an array of User objects.
     */
    private function getMatchingUsers(array $filters): array
    {
        $collector = Repo::user()->getCollector();

        // --- Date filters ---
        if (!empty($filters['registeredAfter'])) {
            $collector->filterRegisteredAfter($filters['registeredAfter']);
        }
        if (!empty($filters['registeredBefore'])) {
            $collector->filterRegisteredBefore($filters['registeredBefore']);
        }

        // --- Status filter ---
        if (!empty($filters['onlyDisabled'])) {
            $collector->filterByStatus(Collector::STATUS_DISABLED);
        } else {
            // Include both active and disabled users by default
            $collector->filterByStatus(Collector::STATUS_ALL);
        }

        // Fetch all matching users from DB
        $users = $collector->getMany()->all();

        // --- Name filters (post-process, no Collector method available) ---
        $needsNameFilter = !empty($filters['missingGivenName'])
            || !empty($filters['missingFamilyName'])
            || !empty($filters['missingBothNames']);

        if (!$needsNameFilter) {
            return $users;
        }

        return array_filter($users, function ($user) use ($filters) {
            $noGiven  = $this->hasNoName($user->getGivenName(null));
            $noFamily = $this->hasNoName($user->getFamilyName(null));

            if (!empty($filters['missingBothNames'])) {
                return $noGiven && $noFamily;
            }

            $match = false;
            if (!empty($filters['missingGivenName']))  $match = $match || $noGiven;
            if (!empty($filters['missingFamilyName'])) $match = $match || $noFamily;

            return $match;
        });
    }

    /**
     * Returns true when a name field (which may be an array of locales or null)
     * contains no non-empty values.
     *
     * @param string|array|null $value Result of getGivenName(null) or getFamilyName(null)
     */
    private function hasNoName(mixed $value): bool
    {
        if (is_null($value)) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        // Array of locale => name entries
        foreach ((array) $value as $name) {
            if (trim((string) $name) !== '') {
                return false;
            }
        }
        return true;
    }
}
