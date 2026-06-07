<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify;

final readonly class Subject
{
    public function __construct(
        public string $kind,
        public string $id,
    ) {}

    public function toArray(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id];
    }
}
