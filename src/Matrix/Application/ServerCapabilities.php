<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Application;

use mod_matrix\Matrix;

/**
 * Informations sur le serveur Matrix et sur le compte du plugin, lues une
 * fois puis gardées en cache (MUC, quelques heures) :
 *
 * - l'identifiant du compte du plugin (GET /account/whoami → user_id) ;
 * - la version de salon par défaut du serveur
 *   (GET /capabilities → capabilities["m.room_versions"]["default"]).
 *
 * Un échec n'est jamais mis en cache : la lecture sera retentée à la
 * prochaine requête Moodle.
 */
final class ServerCapabilities
{
    private const KEY_BOT_USER_ID = 'bot_user_id';
    private const KEY_DEFAULT_ROOM_VERSION = 'default_room_version';

    private $api;
    private $cache;
    private $logger;

    /**
     * @var null|Matrix\Domain\UserId
     */
    private $botUserId;

    /**
     * Mémo pour la requête en cours ; false = pas encore lu.
     *
     * @var false|null|Matrix\Domain\RoomVersion
     */
    private $defaultRoomVersion = false;

    public function __construct(
        Api $api,
        Cache $cache,
        Logger $logger
    ) {
        $this->api = $api;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    public function botUserId(): Matrix\Domain\UserId
    {
        if ($this->botUserId instanceof Matrix\Domain\UserId) {
            return $this->botUserId;
        }

        $cached = $this->cache->get(self::KEY_BOT_USER_ID);

        if (\is_array($cached) && \is_string($cached['user_id'] ?? null) && '' !== $cached['user_id']) {
            $this->botUserId = Matrix\Domain\UserId::fromString($cached['user_id']);

            return $this->botUserId;
        }

        $this->botUserId = $this->api->whoAmI();

        $this->cache->set(self::KEY_BOT_USER_ID, [
            'user_id' => $this->botUserId->toString(),
        ]);

        return $this->botUserId;
    }

    /**
     * null si le serveur n'a pas pu être interrogé ou n'annonce pas de
     * version par défaut (l'échec est journalisé).
     */
    public function defaultRoomVersion(): ?Matrix\Domain\RoomVersion
    {
        if (false !== $this->defaultRoomVersion) {
            return $this->defaultRoomVersion;
        }

        $cached = $this->cache->get(self::KEY_DEFAULT_ROOM_VERSION);

        if (\is_array($cached) && \is_string($cached['version'] ?? null) && '' !== $cached['version']) {
            $this->defaultRoomVersion = Matrix\Domain\RoomVersion::fromString($cached['version']);

            return $this->defaultRoomVersion;
        }

        $this->defaultRoomVersion = $this->fetchDefaultRoomVersion();

        if ($this->defaultRoomVersion instanceof Matrix\Domain\RoomVersion) {
            $this->cache->set(self::KEY_DEFAULT_ROOM_VERSION, [
                'version' => $this->defaultRoomVersion->toString(),
            ]);
        }

        return $this->defaultRoomVersion;
    }

    /**
     * Règle « créateurs privilégiés » appliquée à la version par défaut du
     * serveur. En cas de version inconnue ou d'erreur : false (comportement
     * historique, le créateur reste à 100) et un message dans le journal.
     */
    public function newRoomsHavePrivilegedCreators(): bool
    {
        $roomVersion = $this->defaultRoomVersion();

        if (!$roomVersion instanceof Matrix\Domain\RoomVersion) {
            // Déjà journalisé dans fetchDefaultRoomVersion().
            return false;
        }

        $privileged = $roomVersion->hasPrivilegedCreators();

        if (null === $privileged) {
            $this->logger->warning(\sprintf(
                'Jokko : version de salon par défaut "%s" inconnue du plugin ; le compte créateur est laissé dans power_levels.users (comportement historique).',
                $roomVersion->toString(),
            ));

            return false;
        }

        return $privileged;
    }

    private function fetchDefaultRoomVersion(): ?Matrix\Domain\RoomVersion
    {
        try {
            $capabilities = $this->api->capabilities();
        } catch (\RuntimeException $exception) {
            $this->logger->warning(\sprintf(
                'Jokko : lecture de /capabilities impossible (%s) ; le compte créateur est laissé dans power_levels.users (comportement historique).',
                self::describe($exception),
            ));

            return null;
        }

        $default = $capabilities['capabilities']['m.room_versions']['default'] ?? null;

        if (!\is_string($default) || '' === $default) {
            $this->logger->warning(
                'Jokko : /capabilities ne donne pas de version de salon par défaut (m.room_versions.default) ; le compte créateur est laissé dans power_levels.users (comportement historique).',
            );

            return null;
        }

        return Matrix\Domain\RoomVersion::fromString($default);
    }

    private static function describe(\RuntimeException $exception): string
    {
        if ($exception instanceof Matrix\Domain\ApiError) {
            return \sprintf(
                'HTTP %d, errcode %s, error "%s"',
                $exception->httpStatusCode(),
                $exception->errorCode(),
                $exception->errorMessage(),
            );
        }

        return \trim(\preg_replace('/\s+/', ' ', $exception->getMessage()));
    }
}
