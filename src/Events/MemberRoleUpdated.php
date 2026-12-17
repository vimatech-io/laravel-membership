<?php

declare(strict_types=1);

namespace Vimatech\Membership\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Vimatech\Membership\Models\Membership;

final class MemberRoleUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Membership $membership,
        public readonly string $oldRole,
        public readonly string $newRole,
        public readonly ?Model $actor = null,
    ) {}
}
