<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Domain;

/**
 * Version et créateurs d'un salon existant, lus dans son événement
 * m.room.create (émetteur + content.additional_creators).
 *
 * Dans un salon dont la version donne des droits illimités aux créateurs
 * (MSC4289, version 12), ceux-ci ne doivent jamais apparaître dans
 * m.room.power_levels.users : le serveur refuse l'événement sinon.
 *
 * @psalm-immutable
 */
final class RoomCreators
{
    private $roomVersion;
    private $creators;

    private function __construct(
        RoomVersion $roomVersion,
        UserIdCollection $creators
    ) {
        $this->roomVersion = $roomVersion;
        $this->creators = $creators;
    }

    public static function create(
        RoomVersion $roomVersion,
        UserIdCollection $creators
    ): self {
        return new self(
            $roomVersion,
            $creators,
        );
    }

    public function roomVersion(): RoomVersion
    {
        return $this->roomVersion;
    }

    public function creators(): UserIdCollection
    {
        return $this->creators;
    }

    public function creatorsArePrivileged(): bool
    {
        return true === $this->roomVersion->hasPrivilegedCreators();
    }

    /**
     * Vrai si l'utilisateur est un créateur ET que la version du salon lui
     * donne des droits illimités : son niveau dans "users" ne compte pas.
     */
    public function isPrivilegedCreator(UserId $userId): bool
    {
        if (!$this->creatorsArePrivileged()) {
            return false;
        }

        foreach ($this->creators->toArray() as $creator) {
            if ($creator->equals($userId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retire les créateurs privilégiés d'une table "users" de power_levels
     * (clé = MXID). Ne fait rien si la version du salon ne les privilégie pas.
     *
     * @param array<string, int> $users
     *
     * @return array<string, int>
     */
    public function withoutPrivilegedCreators(array $users): array
    {
        if (!$this->creatorsArePrivileged()) {
            return $users;
        }

        foreach ($this->creators->toArray() as $creator) {
            unset($users[$creator->toString()]);
        }

        return $users;
    }
}
