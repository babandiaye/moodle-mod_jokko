<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Plugin\Infrastructure;

use mod_matrix\Matrix;

/**
 * Cache applicatif MUC (définition "serverinfo" de db/caches.php, durée de
 * vie de quelques heures). Les clés sont préfixées par une empreinte de
 * l'URL du serveur et du jeton : changer l'un ou l'autre dans les réglages
 * du plugin invalide de fait les valeurs en cache.
 */
final class MoodleCache implements Matrix\Application\Cache
{
    private $prefix;

    /**
     * @var null|\cache
     */
    private $cache;

    public function __construct(string $prefix)
    {
        $this->prefix = $prefix;
    }

    public function get(string $key): ?array
    {
        try {
            $value = $this->cache()->get($this->key($key));
        } catch (\Throwable $exception) {
            return null;
        }

        return \is_array($value) ? $value : null;
    }

    public function set(
        string $key,
        array $value
    ): void {
        try {
            $this->cache()->set(
                $this->key($key),
                $value,
            );
        } catch (\Throwable $exception) {
            // Un cache indisponible ne doit pas empêcher de créer un salon.
        }
    }

    private function key(string $key): string
    {
        return $this->prefix . '_' . $key;
    }

    private function cache(): \cache
    {
        if (!$this->cache instanceof \cache) {
            $this->cache = \cache::make(
                'mod_matrix',
                'serverinfo',
            );
        }

        return $this->cache;
    }
}
