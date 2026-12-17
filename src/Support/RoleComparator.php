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
        return $this->compare($actual, $required, $this->enumClassOf($actual) ?? $this->enumClassOf($required));
    }

    public function isAtLeastOnScaleOf(string|BackedEnum $actual, string|BackedEnum $required, string|BackedEnum $reference): bool
    {
        $enum = $this->enumClassOf($actual) ?? $this->enumClassOf($required) ?? $this->enumClassOf($reference);

        return $this->compare($actual, $required, $enum);
    }

    /**
     * @param  class-string<MembershipRole&BackedEnum>|null  $enum
     */
    private function compare(string|BackedEnum $actual, string|BackedEnum $required, ?string $enum): bool
    {
        if ($enum) {
            return $this->enumLevel($enum, $actual) >= $this->enumLevel($enum, $required);
        }

        return $this->configuredLevel($actual) >= $this->configuredLevel($required);
    }

    private function configuredLevel(string|BackedEnum $role): int
    {
        return $this->level($role) ?? throw UnsupportedRoleHierarchyException::withoutLevel($this->normalize($role));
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
