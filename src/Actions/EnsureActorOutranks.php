<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Exceptions\RoleEscalationException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\RoleComparator;

final class EnsureActorOutranks
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
    ) {}

    public function canAdd(Model $membershipable, string|BackedEnum $role, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($membershipable->getMorphClass(), $membershipable->getKey(), $actor);

        $this->ensureAtLeast($actorRole, $role);
    }

    public function canChangeRole(Membership $target, string|BackedEnum $newRole, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($target->membershipable_type, $target->membershipable_id, $actor);

        $this->ensureOutranksTarget($actorRole, $target, $actor);
        $this->ensureAtLeast($actorRole, $newRole);
    }

    public function canRemove(Membership $target, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($target->membershipable_type, $target->membershipable_id, $actor);

        $this->ensureOutranksTarget($actorRole, $target, $actor);
    }

    private function enabled(): bool
    {
        return (bool) config('membership.guards.prevent_role_escalation', false);
    }

    private function actorRole(string $membershipableType, int|string $membershipableId, Model $actor): string
    {
        $model = config('membership.models.membership', Membership::class);

        $role = $model::query()
            ->forMember($actor)
            ->where('membershipable_type', $membershipableType)
            ->where('membershipable_id', $membershipableId)
            ->value('role');

        return $role ?? throw RoleEscalationException::actorNotMember();
    }

    private function ensureOutranksTarget(string $actorRole, Membership $target, Model $actor): void
    {
        $actsOnItself = $target->member_type === $actor->getMorphClass() && $target->member_id == $actor->getKey();

        if (! $actsOnItself && ! $this->roleComparator->isAtLeast($actorRole, $target->role)) {
            throw RoleEscalationException::targetOutranksActor();
        }
    }

    private function ensureAtLeast(string $actorRole, string|BackedEnum $role): void
    {
        if (! $this->roleComparator->isAtLeast($actorRole, $role)) {
            throw new RoleEscalationException;
        }
    }
}
