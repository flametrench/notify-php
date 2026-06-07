<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Notify\Exceptions;

final class InvalidFormatException extends \InvalidArgumentException
{
    public function __construct(
        public readonly string $field,
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message ?: "Invalid value for field: {$field}", $code, $previous);
    }
}
