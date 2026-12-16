<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Events\OwnershipTransferred;
use Vimatech\Membership\Exceptions\CannotTransferOwnershipException;
use Vimatech\Membership\Exceptions\MembershipNotFoundException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;

final class TransferOwnership
{
    public function execute(
        Model $membershipable,
        Model $newOwner,
        ?Model $actor = null,
    ): void {
        $model = config('membership.models.membership', Membership::class);
        $ownerRoles = config('membership.owner_roles', ['owner']);
        $ownerRole = $ownerRoles[0] ?? throw CannotTransferOwnershipException::withoutOwnerRole();

        (new $model)->getConnection()->transaction(function () use ($model, $ownerRoles, $ownerRole, $membershipable, $newOwner, $actor) {
            MembershipLock::ownersAndAdmins($membershipable);

            $newOwnerMembership = $model::query()
                ->forMember($newOwner)
                ->forMembershipable($membershipable)
                ->lockForUpdate()
                ->first() ?? throw new MembershipNotFoundException;

            $previousOwnerMemberships = $model::query()
                ->forMembershipable($membershipable)
                ->whereIn('role', $ownerRoles)
                ->whereKeyNot($newOwnerMembership->getKey())
                ->orderBy($newOwnerMembership->getKeyName())
                ->lockForUpdate()
                ->get();

            if ($previousOwnerMemberships->isEmpty()) {
                if (in_array($newOwnerMembership->role, $ownerRoles, true)) {
                    throw CannotTransferOwnershipException::toCurrentOwner();
                }

                $newOwnerMembership->update(['role' => $ownerRole]);
                OwnershipTransferred::dispatch($newOwnerMembership, $newOwnerMembership, $actor);

                return;
            }

            $demoteToRole = $this->demotionRole($ownerRoles);

            foreach ($previousOwnerMemberships as $previousOwnerMembership) {
                $previousOwnerMembership->update(['role' => $demoteToRole]);
            }

            $newOwnerMembership->update(['role' => $ownerRole]);

            foreach ($previousOwnerMemberships as $previousOwnerMembership) {
                OwnershipTransferred::dispatch($previousOwnerMembership, $newOwnerMembership, $actor);
            }
        });
    }

    /**
     * @param  array<int, string>  $ownerRoles
     */
    private function demotionRole(array $ownerRoles): string
    {
        foreach (config('membership.admin_roles', ['owner', 'admin']) as $role) {
            if (! in_array($role, $ownerRoles, true)) {
                return $role;
            }
        }

        throw CannotTransferOwnershipException::withoutDemotionRole();
    }
}
