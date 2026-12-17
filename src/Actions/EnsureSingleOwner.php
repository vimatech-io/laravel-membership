<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Exceptions\CannotAddMultipleOwnersException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;

final class EnsureSingleOwner
{
    public function execute(Model $membershipable, string $role, ?Membership $membership = null): void
    {
        if (config('membership.allow_multiple_owners', true)) {
            return;
        }

        $ownerRoles = config('membership.owner_roles', ['owner']);

        if (! in_array($role, $ownerRoles, true) || in_array($membership?->role, $ownerRoles, true)) {
            return;
        }

        $model = Membership::configuredClass();

        $ownerExists = MembershipLock::currentKeys($model::query()
            ->forMembershipable($membershipable)
            ->whereIn('role', $ownerRoles)
        )->isNotEmpty();

        if ($ownerExists) {
            throw new CannotAddMultipleOwnersException;
        }
    }
}
