<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify;

use Flametrench\Ids\Id;
use Flametrench\Notify\Exceptions\InvalidFormatException;
use Flametrench\Notify\Exceptions\NotFoundException;
use Flametrench\Notify\Exceptions\PreconditionException;

final class InMemoryNotifyStore implements NotifyStore
{
    /** @var array<string, Notification> */
    private array $notifications = [];

    /**
     * @param callable|null $auditEmitter Optional hook for audit emission.
     *                                    Signature: (string $action, string $notId, string $outcome): void
     */
    /** @var callable|null */
    private readonly mixed $auditEmitter;

    public function __construct(?callable $auditEmitter = null)
    {
        $this->auditEmitter = $auditEmitter;
    }

    public function createNotification(
        string $recipientUsrId,
        string $scope,
        string $type,
        Subject $subject,
        array $data,
    ): Notification {
        $this->validateCreate($recipientUsrId, $scope, $type, $subject, $data);

        $id  = Id::generate('not');
        $now = new \DateTimeImmutable();

        $notification = new Notification(
            id: $id,
            scope: $scope,
            recipientUsrId: $recipientUsrId,
            type: $type,
            subject: $subject,
            data: $data,
            state: NotificationState::Unread,
            createdAt: $now,
            stateChangedAt: $now,
        );

        $this->notifications[$id] = $notification;

        if ($this->auditEmitter !== null) {
            ($this->auditEmitter)('notify.create', $id, 'success');
        }

        return $notification;
    }

    public function getNotification(string $id, string $recipientUsrId): Notification
    {
        return $this->fetchOwned($id, $recipientUsrId);
    }

    public function listNotifications(
        string $recipientUsrId,
        string $scope,
        ?string $cursor = null,
        int $limit = 50,
        ?NotificationState $state = null,
        ?string $type = null,
    ): NotificationPage {
        $limit = max(1, min(200, $limit));

        $all = array_values(array_filter(
            $this->notifications,
            function (Notification $n) use ($recipientUsrId, $scope, $state, $type): bool {
                if ($n->recipientUsrId !== $recipientUsrId) {
                    return false;
                }
                if ($n->scope !== $scope) {
                    return false;
                }
                if ($state !== null && $n->state !== $state) {
                    return false;
                }
                if ($type !== null && $n->type !== $type) {
                    return false;
                }
                return true;
            },
        ));

        usort($all, fn(Notification $a, Notification $b) => strcmp($a->id, $b->id));

        if ($cursor !== null) {
            $all = array_values(array_filter($all, fn(Notification $n) => $n->id > $cursor));
        }

        $page       = array_slice($all, 0, $limit);
        $nextCursor = count($all) > $limit ? end($page)->id : null;

        return new NotificationPage(data: $page, nextCursor: $nextCursor);
    }

    public function countUnread(string $recipientUsrId, string $scope): int
    {
        return count(array_filter(
            $this->notifications,
            fn(Notification $n) =>
                $n->recipientUsrId === $recipientUsrId &&
                $n->scope === $scope &&
                $n->state === NotificationState::Unread,
        ));
    }

    public function markRead(string $id, string $recipientUsrId): Notification
    {
        $n = $this->fetchOwned($id, $recipientUsrId);
        $this->assertNotDismissed($n);

        return $this->replaceState($n, NotificationState::Read);
    }

    public function markUnread(string $id, string $recipientUsrId): Notification
    {
        $n = $this->fetchOwned($id, $recipientUsrId);
        $this->assertNotDismissed($n);

        return $this->replaceState($n, NotificationState::Unread);
    }

    public function dismiss(string $id, string $recipientUsrId): Notification
    {
        $n = $this->fetchOwned($id, $recipientUsrId);
        $this->assertNotDismissed($n);

        $dismissed = $this->replaceState($n, NotificationState::Dismissed);

        if ($this->auditEmitter !== null) {
            ($this->auditEmitter)('notify.dismiss', $id, 'success');
        }

        return $dismissed;
    }

    private function fetchOwned(string $id, string $recipientUsrId): Notification
    {
        $n = $this->notifications[$id] ?? null;

        // Non-existent and cross-recipient both return the same error (non-disclosure).
        if ($n === null || $n->recipientUsrId !== $recipientUsrId) {
            throw new NotFoundException("Notification not found: {$id}");
        }

        return $n;
    }

    private function assertNotDismissed(Notification $n): void
    {
        if ($n->state === NotificationState::Dismissed) {
            throw new PreconditionException(
                "Notification {$n->id} is dismissed and accepts no further state changes."
            );
        }
    }

    private function replaceState(Notification $n, NotificationState $newState): Notification
    {
        $updated = new Notification(
            id: $n->id,
            scope: $n->scope,
            recipientUsrId: $n->recipientUsrId,
            type: $n->type,
            subject: $n->subject,
            data: $n->data,
            state: $newState,
            createdAt: $n->createdAt,
            stateChangedAt: new \DateTimeImmutable(),
        );

        $this->notifications[$n->id] = $updated;

        return $updated;
    }

    private function validateCreate(
        string $recipientUsrId,
        string $scope,
        string $type,
        Subject $subject,
        array $data,
    ): void {
        if (preg_match('/^usr_[0-9a-f]{32}$/', $recipientUsrId) !== 1) {
            throw new InvalidFormatException('recipient_usr_id', "recipient_usr_id must be usr_<32hex>, got: {$recipientUsrId}");
        }

        if (preg_match('/^org_[0-9a-f]{32}$/', $scope) !== 1) {
            throw new InvalidFormatException('scope', "scope must be org_<32hex>, got: {$scope}");
        }

        if (preg_match('/^[a-z0-9._-]{1,64}$/', $type) !== 1) {
            throw new InvalidFormatException('type', "type must match ^[a-z0-9._-]{1,64}\$, got: {$type}");
        }

        if ($subject->kind === '' || $subject->id === '') {
            throw new InvalidFormatException('subject', 'subject.kind and subject.id must both be non-empty.');
        }

        $encoded = json_encode($data);
        if ($encoded === false || strlen($encoded) > 16_384) {
            throw new InvalidFormatException('data', 'data must be a JSON object ≤ 16 KB.');
        }
    }
}
