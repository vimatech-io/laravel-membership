<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Events\MemberRoleUpdated;
use Vimatech\Membership\Exceptions\MembershipNotFoundException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;
use Vimatech\Membership\Support\RoleComparator;

final class UpdateMemberRole
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
        private readonly EnsureNotLastOwner $ensureNotLastOwner,
        private readonly EnsureNotLastAdmin $ensureNotLastAdmin,
        private readonly EnsureRoleCanBeChanged $ensureRoleCanBeChanged,
        private readonly EnsureSingleOwner $ensureSingleOwner,
    ) {}

    public function execute(
        Model $membershipable,
        Model $member,
        string|BackedEnum $role,
        ?Model $actor = null,
    ): Membership {
        $model = config('membership.models.membership', Membership::class);

        return (new $model)->getConnection()->transaction(function () use ($model, $membershipable, $member, $role, $actor) {
            MembershipLock::ownersAndAdmins($membershipable);

            $membership = $model::query()
                ->forMember($member)
                ->forMembershipable($membershipable)
                ->lockForUpdate()
                ->first() ?? throw new MembershipNotFoundException;

            $newRole = $this->roleComparator->normalize($role);
            $oldRole = $membership->role;

            if ($oldRole === $newRole) {
                return $membership;
            }

            $this->ensureRoleCanBeChanged->execute($membership, $role, $actor);
            $this->ensureNotLastOwner->execute($membership);
            $this->ensureNotLastAdmin->execute($membership);

            if (! in_array($oldRole, config('membership.owner_roles', ['owner']))) {
                $this->ensureSingleOwner->execute($membershipable, $newRole);
            }

            $membership->update(['role' => $newRole]);

            MemberRoleUpdated::dispatch($membership, $oldRole, $newRole, $actor);

            return $membership;
        });
    }
}
