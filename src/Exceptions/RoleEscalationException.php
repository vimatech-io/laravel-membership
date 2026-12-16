<?php

declare(strict_types=1);

namespace Vimatech\Membership\Exceptions;

use RuntimeException;

final class RoleEscalationException extends RuntimeException
{
    public function __construct(string $message = 'Cannot assign a role higher than your own.')
    {
        parent::__construct($message);
    }

    public static function actorNotMember(): self
    {
        return new self('The actor is not a member of this entity, so it cannot manage its members.');
    }

    public static function targetOutranksActor(): self
    {
        return new self('The member acted on outranks the actor.');
    }
}
