<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify;

use Flametrench\Notify\Exceptions\InvalidFormatException;
use Flametrench\Notify\Exceptions\NotFoundException;
use Flametrench\Notify\Exceptions\PreconditionException;

interface NotifyStore
{
    /**
     * Create a notification for a recipient.
     *
     * @param array<string, mixed> $data Free-form record content ≤ 16 KB.
     * @throws InvalidFormatException For invalid field values.
     */
    public function createNotification(
        string $recipientUsrId,
        string $scope,
        string $type,
        Subject $subject,
        array $data,
    ): Notification;

    /**
     * Fetch a notification by id.
     *
     * Cross-recipient and non-existent targets both raise NotFoundException.
     *
     * @throws NotFoundException If the notification does not exist or belongs to another recipient.
     */
    public function getNotification(string $id, string $recipientUsrId): Notification;

    /**
     * Cursor-paginated inbox for a recipient within a scope.
     *
     * @throws InvalidFormatException For invalid parameter values.
     */
    public function listNotifications(
        string $recipientUsrId,
        string $scope,
        ?string $cursor = null,
        int $limit = 50,
        ?NotificationState $state = null,
        ?string $type = null,
    ): NotificationPage;

    /**
     * Count unread notifications for a recipient within a scope.
     */
    public function countUnread(string $recipientUsrId, string $scope): int;

    /**
     * Mark a notification as read.
     *
     * @throws NotFoundException If the notification does not exist or belongs to another recipient.
     * @throws PreconditionException If the notification is already dismissed.
     */
    public function markRead(string $id, string $recipientUsrId): Notification;

    /**
     * Mark a notification as unread.
     *
     * @throws NotFoundException If the notification does not exist or belongs to another recipient.
     * @throws PreconditionException If the notification is already dismissed.
     */
    public function markUnread(string $id, string $recipientUsrId): Notification;

    /**
     * Terminal-dismiss a notification. No further state changes are permitted after this.
     *
     * @throws NotFoundException If the notification does not exist or belongs to another recipient.
     * @throws PreconditionException If the notification is already dismissed.
     */
    public function dismiss(string $id, string $recipientUsrId): Notification;
}
