<?php

declare(strict_types=1);

/**
 * @package   mod_matrix
 * @copyright 2022, New Vector Ltd (Trading as Element)
 * @license   SPDX-License-Identifier: Apache-2.0
 */

namespace mod_matrix\Matrix\Application;

use mod_matrix\Matrix;

final class RoomService
{
    private $api;
    private $serverCapabilities;
    private $logger;

    public function __construct(
        Matrix\Application\Api $api,
        Matrix\Application\ServerCapabilities $serverCapabilities,
        Matrix\Application\Logger $logger
    ) {
        $this->api = $api;
        $this->serverCapabilities = $serverCapabilities;
        $this->logger = $logger;
    }

    public function createRoom(
        Matrix\Domain\RoomName $name,
        Matrix\Domain\RoomTopic $topic,
        array $creationContent,
        ?Matrix\Domain\Url $avatarMxc = null
    ): Matrix\Domain\RoomId {
        $whoami = $this->serverCapabilities->botUserId();

        // MSC4289 (salons v12) : le créateur a des droits illimités et NE DOIT
        // PAS figurer dans power_levels.users (sinon createRoom → 400). En
        // version 10, il DOIT y rester à 100, sinon il perd ses droits.
        // room_version n'est volontairement pas fixé : on suit le serveur.
        $usersPowerLevels = [];

        if (!$this->serverCapabilities->newRoomsHavePrivilegedCreators()) {
            $usersPowerLevels[$whoami->toString()] = Matrix\Domain\PowerLevel::bot()->toInt();
        }

        $botPowerLevel = Matrix\Domain\PowerLevel::bot();
        $staffPowerLevel = Matrix\Domain\PowerLevel::staff();
        $redactorPowerLevel = Matrix\Domain\PowerLevel::redactor();

        $initialState = [
            // https://spec.matrix.org/latest/client-server-api/#mroomencryption
            // Chiffrement E2E activé via algorithme Megolm (recommandé Matrix).
            [
                'content' => [
                    'algorithm' => 'm.megolm.v1.aes-sha2',
                ],
                'state_key' => '',
                'type' => 'm.room.encryption',
            ],
            // https://spec.matrix.org/latest/client-server-api/#mroomguest_access
            [
                'content' => [
                    'guest_access' => 'forbidden',
                ],
                'state_key' => '',
                'type' => 'm.room.guest_access',
            ],
            // https://spec.matrix.org/latest/client-server-api/#mroomhistory_visibility
            [
                'content' => [
                    'history_visibility' => 'shared',
                ],
                'state_key' => '',
                'type' => 'm.room.history_visibility',
            ],
        ];

        // https://spec.matrix.org/latest/client-server-api/#mroomavatar
        // Un salon avec avatar (et un membre du staff invité dès la création,
        // voir Plugin\Application\RoomService) évite de rester dans l'état à
        // 2 membres qui fait classer certains clients (dont Element) le salon
        // comme une discussion privée plutôt qu'un salon de groupe.
        if ($avatarMxc instanceof Matrix\Domain\Url && '' !== $avatarMxc->toString()) {
            $initialState[] = [
                'content' => [
                    'url' => $avatarMxc->toString(),
                ],
                'state_key' => '',
                'type' => 'm.room.avatar',
            ];
        }

        $powerLevelContentOverride = [
            'ban' => $botPowerLevel->toInt(),
            'events' => [
                // https://spec.matrix.org/latest/client-server-api/#mroomavatar
                'm.room.avatar' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomcanonical_alias
                'm.room.canonical_alias' => Matrix\Domain\PowerLevel::staff()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomencryption
                'm.room.encryption' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomguest_access
                'm.room.guest_access' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomhistory_visibility
                'm.room.history_visibility' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomjoin_rules
                'm.room.join_rules' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomname
                'm.room.name' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroompower_levels
                'm.room.power_levels' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomserver_acl
                'm.room.server_acl' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomtombstone
                'm.room.tombstone' => Matrix\Domain\PowerLevel::bot()->toInt(),
                // https://spec.matrix.org/latest/client-server-api/#mroomtopic
                'm.room.topic' => Matrix\Domain\PowerLevel::bot()->toInt(),
            ],
            'events_default' => 0,
            'invite' => $botPowerLevel->toInt(),
            'kick' => $botPowerLevel->toInt(),
            'redact' => $redactorPowerLevel->toInt(),
            'state_default' => $staffPowerLevel->toInt(),
        ];

        // Un tableau PHP vide serait encodé en [] (liste JSON) et non en {} :
        // on omet alors la clé, le serveur applique sa table par défaut.
        if ([] !== $usersPowerLevels) {
            $powerLevelContentOverride['users'] = $usersPowerLevels;
        }

        try {
            return $this->api->createRoom([
                'creation_content' => $creationContent,
                'initial_state' => $initialState,
                'name' => $name->toString(),
                'power_level_content_override' => $powerLevelContentOverride,
                'preset' => 'private_chat',
                'topic' => $topic->toString(),
            ]);
        } catch (\RuntimeException $exception) {
            $this->logger->error(\sprintf(
                'Jokko : échec de createRoom pour le salon "%s" (version de salon par défaut du serveur : %s ; compte créateur %s dans power_levels.users) : %s',
                $name->toString(),
                self::describeRoomVersion($this->serverCapabilities->defaultRoomVersion()),
                [] === $usersPowerLevels ? 'absent' : 'présent',
                self::describeException($exception),
            ));

            throw $exception;
        }
    }

    private static function describeRoomVersion(?Matrix\Domain\RoomVersion $roomVersion): string
    {
        if (!$roomVersion instanceof Matrix\Domain\RoomVersion) {
            return 'inconnue';
        }

        return $roomVersion->toString();
    }

    private static function describeException(\RuntimeException $exception): string
    {
        if ($exception instanceof Matrix\Domain\ApiError) {
            return \sprintf(
                'HTTP %d, errcode %s, error "%s"',
                $exception->httpStatusCode(),
                $exception->errorCode(),
                $exception->errorMessage(),
            );
        }

        return \trim((string) \preg_replace('/\s+/', ' ', $exception->getMessage()));
    }

    /**
     * Idempotent : si le salon a déjà été supprimé/purgé côté Matrix (par
     * exemple directement via la console d'administration Synapse), l'API
     * répond par une erreur structurée (M_NOT_FOUND ou M_FORBIDDEN — Synapse
     * ne distingue pas de façon fiable « le salon n'a jamais existé » de
     * « le bot n'y est plus »). On considère alors qu'il n'y a plus rien à
     * nettoyer côté Matrix et on revient sans erreur, plutôt que de faire
     * échouer tout l'appelant (ex. la suppression du cours Moodle).
     */
    public function removeRoom(Matrix\Domain\RoomId $roomId): void
    {
        try {
            $userIdsOfUsersInRoom = $this->api->listUsers($roomId);
        } catch (Matrix\Domain\ApiError $exception) {
            if (self::isRoomAlreadyGone($exception)) {
                return;
            }

            throw $exception;
        }

        $userIdOfBot = $this->serverCapabilities->botUserId();

        foreach ($userIdsOfUsersInRoom->toArray() as $userId) {
            if ($userId->equals($userIdOfBot)) {
                continue;
            }

            $this->api->kickUser(
                $roomId,
                $userId,
            );
        }

        $this->api->kickUser(
            $roomId,
            $userIdOfBot,
        );
    }

    private static function isRoomAlreadyGone(Matrix\Domain\ApiError $exception): bool
    {
        return \in_array(
            $exception->errorCode(),
            [
                'M_NOT_FOUND',
                'M_FORBIDDEN',
            ],
            true,
        );
    }

    public function updateRoom(
        Matrix\Domain\RoomId $roomId,
        Matrix\Domain\RoomName $roomName,
        Matrix\Domain\RoomTopic $roomTopic
    ): void {
        $this->api->setState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.name'),
            Matrix\Domain\StateKey::fromString(''),
            [
                'name' => $roomName->toString(),
            ],
        );

        $this->api->setState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.topic'),
            Matrix\Domain\StateKey::fromString(''),
            [
                'topic' => $roomTopic->toString(),
            ],
        );
    }

    /**
     * Invitation paresseuse : invite UN seul utilisateur au moment où il
     * demande à rejoindre le salon (clic sur « Entrer dans le salon »).
     *
     * Idempotent : on lit d'abord l'état d'adhésion ciblé de l'utilisateur
     * (une seule requête, indépendante de la taille du salon) afin de ne pas
     * ré-inviter un membre déjà présent ou déjà invité.
     */
    public function inviteUserToRoom(
        Matrix\Domain\RoomId $roomId,
        Matrix\Domain\UserId $userId,
        bool $asStaff
    ): void {
        if (!$this->isUserInRoom($roomId, $userId)) {
            $this->api->inviteUser(
                $roomId,
                $userId,
            );
        }

        if ($asStaff) {
            $this->grantStaffPowerLevel(
                $roomId,
                $userId,
            );
        }
    }

    private function isUserInRoom(
        Matrix\Domain\RoomId $roomId,
        Matrix\Domain\UserId $userId
    ): bool {
        try {
            $membership = $this->api->getState(
                $roomId,
                Matrix\Domain\EventType::fromString('m.room.member'),
                Matrix\Domain\StateKey::fromString($userId->toString()),
            );
        } catch (\RuntimeException $exception) {
            // Aucun état d'adhésion pour cet utilisateur (404) => pas dans le salon.
            return false;
        }

        if (!\is_array($membership) || !\array_key_exists('membership', $membership)) {
            return false;
        }

        return \in_array(
            $membership['membership'],
            [
                Matrix\Domain\Membership::invite()->toString(),
                Matrix\Domain\Membership::join()->toString(),
            ],
            true,
        );
    }

    private function grantStaffPowerLevel(
        Matrix\Domain\RoomId $roomId,
        Matrix\Domain\UserId $userId
    ): void {
        $roomCreators = $this->loadRoomCreators($roomId);

        // Un créateur d'un salon v12 a des droits illimités : rien à promouvoir,
        // et l'inscrire dans "users" ferait refuser l'événement.
        if ($roomCreators instanceof Matrix\Domain\RoomCreators && $roomCreators->isPrivilegedCreator($userId)) {
            return;
        }

        $powerLevels = $this->api->getState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.power_levels'),
            Matrix\Domain\StateKey::fromString(''),
        );

        if (!\is_array($powerLevels)) {
            return;
        }

        if (!\array_key_exists('users', $powerLevels) || !\is_array($powerLevels['users'])) {
            $powerLevels['users'] = [];
        }

        $staffPowerLevel = Matrix\Domain\PowerLevel::staff()->toInt();

        // Déjà au bon niveau : rien à écrire.
        if (($powerLevels['users'][$userId->toString()] ?? null) === $staffPowerLevel) {
            return;
        }

        $powerLevels['users'][$userId->toString()] = $staffPowerLevel;

        if ($roomCreators instanceof Matrix\Domain\RoomCreators) {
            $powerLevels['users'] = $roomCreators->withoutPrivilegedCreators($powerLevels['users']);
        }

        $powerLevels = self::encodableAsJsonObject($powerLevels);

        $this->api->setState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.power_levels'),
            Matrix\Domain\StateKey::fromString(''),
            $powerLevels,
        );
    }

    public function synchronizeRoomMembers(
        Matrix\Domain\RoomId $roomId,
        Matrix\Domain\UserIdCollection $userIdsOfUsers,
        Matrix\Domain\UserIdCollection $userIdsOfStaff
    ): void {
        $userIdsOfUsersInRoom = $this->api->listUsers($roomId);

        $userIdsOfUsersAndStaff = $userIdsOfUsers->merge($userIdsOfStaff);

        $userIdsOfUsersNotYetInRoom = $userIdsOfUsersAndStaff->diff($userIdsOfUsersInRoom);

        foreach ($userIdsOfUsersNotYetInRoom->toArray() as $userIdOfUserNotYetInRoom) {
            $this->api->inviteUser(
                $roomId,
                $userIdOfUserNotYetInRoom,
            );
        }

        $matrixUserIdOfBot = $this->serverCapabilities->botUserId();

        $roomCreators = $this->loadRoomCreators($roomId);

        $powerLevels = $this->api->getState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.power_levels'),
            Matrix\Domain\StateKey::fromString(''),
        );

        $users = \array_merge(
            [
                $matrixUserIdOfBot->toString() => Matrix\Domain\PowerLevel::bot()->toInt(),
            ],
            \array_combine(
                \array_map(static function (Matrix\Domain\UserId $userId): string {
                    return $userId->toString();
                }, $userIdsOfUsers->toArray()),
                \array_fill(
                    0,
                    \count($userIdsOfUsers->toArray()),
                    Matrix\Domain\PowerLevel::default()->toInt(),
                ),
            ),
            \array_combine(
                \array_map(static function (Matrix\Domain\UserId $userId): string {
                    return $userId->toString();
                }, $userIdsOfStaff->toArray()),
                \array_fill(
                    0,
                    \count($userIdsOfStaff->toArray()),
                    Matrix\Domain\PowerLevel::staff()->toInt(),
                ),
            ),
        );

        // Salon v12 : ni le bot (s'il est créateur) ni les autres créateurs
        // ne doivent figurer dans "users".
        if ($roomCreators instanceof Matrix\Domain\RoomCreators) {
            $users = $roomCreators->withoutPrivilegedCreators($users);
        }

        $powerLevels['users'] = $users;

        $powerLevels = self::encodableAsJsonObject($powerLevels);

        $this->api->setState(
            $roomId,
            Matrix\Domain\EventType::fromString('m.room.power_levels'),
            Matrix\Domain\StateKey::fromString(''),
            $powerLevels,
        );

        $userIdsOfUsersAllowedInRoom = Matrix\Domain\UserIdCollection::fromUserIds($matrixUserIdOfBot)
            ->merge($userIdsOfUsers)
            ->merge($userIdsOfStaff);

        $userIdsOfUsersNotAllowedInRoom = $userIdsOfUsersInRoom->diff($userIdsOfUsersAllowedInRoom);

        foreach ($userIdsOfUsersNotAllowedInRoom->toArray() as $userIdOfUserNotAllowedInRoom) {
            $this->api->kickUser(
                $roomId,
                $userIdOfUserNotAllowedInRoom,
            );
        }
    }
    /**
     * Lit la version et les créateurs du salon dans son événement
     * m.room.create. null si la lecture échoue (comportement historique,
     * journalisé).
     */
    private function loadRoomCreators(Matrix\Domain\RoomId $roomId): ?Matrix\Domain\RoomCreators
    {
        try {
            $event = $this->api->getStateEvent(
                $roomId,
                Matrix\Domain\EventType::fromString('m.room.create'),
                Matrix\Domain\StateKey::fromString(''),
            );
        } catch (\RuntimeException $exception) {
            $this->logger->warning(\sprintf(
                'Jokko : lecture de m.room.create impossible pour le salon %s (%s) ; mise à jour des droits selon le comportement historique.',
                $roomId->toString(),
                self::describeException($exception),
            ));

            return null;
        }

        // Avec ?format=event le serveur renvoie l'événement complet ; un
        // serveur qui ignorerait ce paramètre renverrait le seul contenu.
        $hasEnvelope = \array_key_exists('content', $event) && \is_array($event['content']);
        $content = $hasEnvelope ? $event['content'] : $event;

        $roomVersion = \is_string($content['room_version'] ?? null) && '' !== $content['room_version']
            ? Matrix\Domain\RoomVersion::fromString($content['room_version'])
            : Matrix\Domain\RoomVersion::implicit();

        $creatorIds = [];

        if ($hasEnvelope && \is_string($event['sender'] ?? null)) {
            $creatorIds[] = $event['sender'];
        } elseif (\is_string($content['creator'] ?? null)) {
            // Versions 1 à 10 : le contenu porte aussi "creator".
            $creatorIds[] = $content['creator'];
        }

        if (\is_array($content['additional_creators'] ?? null)) {
            foreach ($content['additional_creators'] as $additionalCreator) {
                if (\is_string($additionalCreator)) {
                    $creatorIds[] = $additionalCreator;
                }
            }
        }

        if (null === $roomVersion->hasPrivilegedCreators()) {
            $this->logger->warning(\sprintf(
                'Jokko : version "%s" du salon %s inconnue du plugin ; mise à jour des droits selon le comportement historique.',
                $roomVersion->toString(),
                $roomId->toString(),
            ));
        } elseif (true === $roomVersion->hasPrivilegedCreators() && [] === $creatorIds) {
            $this->logger->warning(\sprintf(
                'Jokko : créateurs du salon %s (version %s) introuvables dans m.room.create.',
                $roomId->toString(),
                $roomVersion->toString(),
            ));
        }

        return Matrix\Domain\RoomCreators::create(
            $roomVersion,
            Matrix\Domain\UserIdCollection::fromUserIds(...\array_map(static function (string $userId): Matrix\Domain\UserId {
                return Matrix\Domain\UserId::fromString($userId);
            }, \array_values(\array_unique($creatorIds)))),
        );
    }

    /**
     * Les tables "users", "events" et "notifications" de power_levels sont des
     * objets JSON : vides, PHP les encoderait en [] et le serveur refuserait
     * l'événement.
     *
     * @param array<string, mixed> $powerLevels
     *
     * @return array<string, mixed>
     */
    private static function encodableAsJsonObject(array $powerLevels): array
    {
        foreach (['users', 'events', 'notifications'] as $key) {
            if (\array_key_exists($key, $powerLevels) && [] === $powerLevels[$key]) {
                $powerLevels[$key] = new \stdClass();
            }
        }

        return $powerLevels;
    }
}
