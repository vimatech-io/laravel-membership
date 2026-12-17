<?php

declare(strict_types=1);

namespace Vimatech\Membership\Exceptions;

use RuntimeException;

final class UnsupportedRoleHierarchyException extends RuntimeException
{
    public function __construct(string $message = 'A role cannot be ranked: give it a level in membership.roles, or compare it with a MembershipRole enum that declares it.')
    {
        parent::__construct($message);
    }

    public static function withoutLevel(string $role): self
    {
        return new self(sprintf('Role "%s" has no level in membership.roles, so it cannot be ranked. Add it to membership.roles.', $role));
    }

    public static function notInEnum(string $role, string $enum): self
    {
        return new self(sprintf('Role "%s" is not a case of %s, so it cannot be ranked against it. Roles compared with an enum are ranked by that enum alone.', $role, $enum));
    }
}
