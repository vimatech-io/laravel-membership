<?php

declare(strict_types=1);

namespace Vimatech\Membership\Support;

use BackedEnum;
use Vimatech\Membership\Contracts\MembershipRole;
use Vimatech\Membership\Exceptions\UnsupportedRoleHierarchyException;

final class RoleComparator
{
    public function normalize(string|BackedEnum $role): string
    {
        return $role instanceof BackedEnum ? $role->value : $role;
    }

    public function level(string|BackedEnum $role): ?int
    {
        if ($role instanceof MembershipRole) {
            return $role->level();
        }

        $normalized = $this->normalize($role);
        $configRoles = config('membership.roles', []);

        return $configRoles[$normalized] ?? null;
    }

    public function isAtLeast(string|BackedEnum $actual, string|BackedEnum $required): bool
    {
        $enum = $this->enumClassOf($actual) ?? $this->enumClassOf($required);

        if ($enum) {
            return $this->enumLevel($enum, $actual) >= $this->enumLevel($enum, $required);
        }

        $actualLevel = $this->level($actual);
        $requiredLevel = $this->level($required);

        if ($actualLevel === null || $requiredLevel === null) {
            throw new UnsupportedRoleHierarchyException;
        }

        return $actualLevel >= $requiredLevel;
    }

    /**
     * @return class-string<MembershipRole&BackedEnum>|null
     */
    private function enumClassOf(string|BackedEnum $role): ?string
    {
        return $role instanceof MembershipRole ? $role::class : null;
    }

    /**
     * @param  class-string<MembershipRole&BackedEnum>  $enum
     */
    private function enumLevel(string $enum, string|BackedEnum $role): int
    {
        $case = $role instanceof $enum ? $role : $enum::tryFrom($this->normalize($role));

        return $case?->level() ?? throw UnsupportedRoleHierarchyException::notInEnum($this->normalize($role), $enum);
    }
}
