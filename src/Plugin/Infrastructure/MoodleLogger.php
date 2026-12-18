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
 * Journal Moodle : error_log() (journal d'erreurs PHP du serveur web, ou
 * sortie du cron en CLI) pour que l'information reste disponible même sans
 * mode débogage, et debugging() pour l'afficher aux développeurs.
 */
final class MoodleLogger implements Matrix\Application\Logger
{
    public function warning(string $message): void
    {
        $this->write('WARNING', $message);
    }

    public function error(string $message): void
    {
        $this->write('ERROR', $message);
    }

    private function write(
        string $level,
        string $message
    ): void {
        \error_log(\sprintf(
            '[mod_matrix] %s %s',
            $level,
            $message,
        ));

        if (\function_exists('debugging')) {
            debugging($message, DEBUG_DEVELOPER);
        }
    }
}
