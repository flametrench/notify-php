<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify;

final readonly class Notification
{
    public function __construct(
        public string            $id,
        public string            $scope,
        public string            $recipientUsrId,
        public string            $type,
        public Subject           $subject,
        public array             $data,
        public NotificationState $state,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $stateChangedAt,
    ) {}

    private static function fmtTs(\DateTimeImmutable $dt): string
    {
        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'scope'            => $this->scope,
            'recipient_usr_id' => $this->recipientUsrId,
            'type'             => $this->type,
            'subject'          => $this->subject->toArray(),
            'data'             => $this->data,
            'state'            => $this->state->value,
            'created_at'       => self::fmtTs($this->createdAt),
            'state_changed_at' => self::fmtTs($this->stateChangedAt),
        ];
    }
}
