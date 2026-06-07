<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify;

enum NotificationState: string
{
    case Unread    = 'unread';
    case Read      = 'read';
    case Dismissed = 'dismissed';
}
