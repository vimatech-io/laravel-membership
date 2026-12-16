<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Exceptions\CannotAddMultipleOwnersException;
use Vimatech\Membership\Models\Membership;

final class EnsureSingleOwner
{
    public function execute(Model $membershipable, string $role): void
    {
        if (config('membership.allow_multiple_owners', true)) {
            return;
        }

        $ownerRoles = config('membership.owner_roles', ['owner']);

        if (! in_array($role, $ownerRoles)) {
            return;
        }

        $model = config('membership.models.membership', Membership::class);

        $ownerExists = $model::query()
            ->forMembershipable($membershipable)
            ->whereIn('role', $ownerRoles)
            ->lockForUpdate()
            ->pluck((new $model)->getKeyName())
            ->isNotEmpty();

        if ($ownerExists) {
            throw new CannotAddMultipleOwnersException;
        }
    }
}
