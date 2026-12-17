<?php

declare(strict_types=1);

namespace Vimatech\Membership\Exceptions;

use RuntimeException;

/**
 * @deprecated 1.2.0 Never thrown by the package. Will be removed in 2.0.0.
 */
final class InvalidRoleException extends RuntimeException
{
    public function __construct(string $role)
    {
        parent::__construct("Invalid role: {$role}.");
    }
}
