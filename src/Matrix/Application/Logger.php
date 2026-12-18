<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Application;

/**
 * Journal technique (implémenté côté Moodle par error_log + debugging).
 */
interface Logger
{
    public function warning(string $message): void;

    public function error(string $message): void;
}
