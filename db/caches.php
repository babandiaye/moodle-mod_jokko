<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

\defined('MOODLE_INTERNAL') || exit();

/**
 * @see https://moodledev.io/docs/apis/subsystems/muc
 */
$definitions = [
    // Compte du plugin (whoami) et version de salon par défaut du serveur
    // Matrix (capabilities) : relus au plus toutes les 4 heures.
    'serverinfo' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => true,
        'staticaccelerationsize' => 4,
        'ttl' => 4 * 3600,
    ],
];
