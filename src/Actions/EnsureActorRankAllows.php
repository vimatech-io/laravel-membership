<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Exceptions\RoleEscalationException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\RoleComparator;

final class EnsureActorRankAllows
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
    ) {}

    public function ensureActorIsMember(Model $membershipable, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $this->actorRole($membershipable->getMorphClass(), $membershipable->getKey(), $actor);
    }

    public function addition(Model $membershipable, string|BackedEnum $role, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($membershipable->getMorphClass(), $membershipable->getKey(), $actor);

        $this->ensureAtLeast($actorRole, $role);
    }

    public function roleChange(Membership $target, string|BackedEnum $newRole, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($target->membershipable_type, $target->membershipable_id, $actor);

        $this->ensureNotOutrankedByTarget($actorRole, $target, $actor, $newRole);
        $this->ensureAtLeast($actorRole, $newRole);
    }

    public function removal(Membership $target, ?Model $actor): void
    {
        if (! $actor || ! $this->enabled()) {
            return;
        }

        $actorRole = $this->actorRole($target->membershipable_type, $target->membershipable_id, $actor);

        $this->ensureNotOutrankedByTarget($actorRole, $target, $actor);
    }

    private function enabled(): bool
    {
        return (bool) config('membership.guards.prevent_role_escalation', false);
    }

    private function actorRole(string $membershipableType, int|string $membershipableId, Model $actor): string
    {
        $model = Membership::configuredClass();

        $role = $model::query()
            ->forMember($actor)
            ->where('membershipable_type', $membershipableType)
            ->where('membershipable_id', $membershipableId)
            ->lockForUpdate()
            ->value('role');

        return $role ?? throw RoleEscalationException::actorNotMember();
    }

    private function ensureNotOutrankedByTarget(string $actorRole, Membership $target, Model $actor, string|BackedEnum|null $newRole = null): void
    {
        if ($target->isHeldBy($actor)) {
            return;
        }

        if (! $this->roleComparator->isAtLeastOnScaleOf($actorRole, $target->role, $newRole ?? $target->role)) {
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
