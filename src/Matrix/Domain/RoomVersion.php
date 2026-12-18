<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2026, UNCHK
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Domain;

/**
 * Version de salon Matrix ("10", "11", "12", "org.matrix.hydra.11", ...).
 *
 * @see https://spec.matrix.org/latest/rooms/
 * @see https://github.com/matrix-org/matrix-spec-proposals/pull/4289 (MSC4289 : créateurs privilégiés)
 *
 * @psalm-immutable
 */
final class RoomVersion
{
    /**
     * Version expérimentale de Synapse qui, comme la version 12, donne des
     * droits illimités aux créateurs.
     */
    private const HYDRA = 'org.matrix.hydra.11';

    private $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    /**
     * La spec : un événement m.room.create sans "room_version" est en version 1.
     */
    public static function implicit(): self
    {
        return new self('1');
    }

    public function toString(): string
    {
        return $this->value;
    }

    /**
     * true  : les créateurs ont des droits illimités et NE DOIVENT PAS figurer
     *         dans m.room.power_levels.users (version >= 12, ou hydra.11) ;
     * false : version entière < 12, le créateur doit garder son niveau 100 ;
     * null  : version inconnue (l'appelant garde le comportement historique).
     */
    public function hasPrivilegedCreators(): ?bool
    {
        if (self::HYDRA === $this->value) {
            return true;
        }

        if (1 === \preg_match('/^[1-9][0-9]*$/', $this->value)) {
            return (int) $this->value >= 12;
        }

        return null;
    }
}
