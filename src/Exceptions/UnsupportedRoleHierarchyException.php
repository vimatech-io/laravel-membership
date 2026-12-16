<?php

declare(strict_types=1);

namespace Vimatech\Membership\Exceptions;

use RuntimeException;

final class UnsupportedRoleHierarchyException extends RuntimeException
{
    public function __construct(string $message = 'Role hierarchy is not supported for plain string roles without configured levels.')
    {
        parent::__construct($message);
    }

    public static function notInEnum(string $role, string $enum): self
    {
        return new self(sprintf('Role "%s" is not a case of %s, so it cannot be ranked against it. Roles compared with an enum are ranked by that enum alone.', $role, $enum));
    }
}
