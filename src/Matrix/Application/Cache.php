<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Application;

/**
 * Cache clé/valeur à durée de vie limitée (implémenté par le MUC de Moodle).
 */
interface Cache
{
    /**
     * @return null|array<string, mixed> null si absent ou expiré
     */
    public function get(string $key): ?array;

    /**
     * @param array<string, mixed> $value
     */
    public function set(
        string $key,
        array $value
    ): void;
}
