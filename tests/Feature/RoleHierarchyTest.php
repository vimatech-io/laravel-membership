<?php

declare(strict_types=1);

use Vimatech\Membership\Exceptions\RoleEscalationException;
use Vimatech\Membership\Exceptions\UnsupportedRoleHierarchyException;
use Vimatech\Membership\Tests\Fixtures\BillingRole;
use Vimatech\Membership\Tests\Fixtures\CompactRole;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    $this->organization = Organization::create(['name' => 'Acme']);
    $this->user = User::create(['name' => 'Member']);
});

it('does not rank a plain member as an admin when the enum levels differ from the configured ones', function () {
    $this->organization->addMember($this->user, CompactRole::Member);

    expect($this->user->hasRoleAtLeast($this->organization, CompactRole::Admin))->toBeFalse()
        ->and($this->user->hasRoleAtLeast($this->organization, CompactRole::Member))->toBeTrue();
});

it('refuses an escalation expressed with an enum whose levels differ from the configured ones', function () {
    config()->set('membership.guards.prevent_role_escalation', true);
    $admin = User::create(['name' => 'Admin']);
    $this->organization->addMember($admin, CompactRole::Admin);
    $this->organization->addMember($this->user, CompactRole::Member);

    expect(fn () => $this->organization->updateMemberRole($this->user, CompactRole::Owner, actor: $admin))
        ->toThrow(RoleEscalationException::class);

    expect($this->organization->membershipFor($this->user)->role)->toBe('member');
});

it('ranks the target of a role change with the enum of the new role', function () {
    config()->set('membership.guards.prevent_role_escalation', true);
    $admin = User::create(['name' => 'Admin']);
    $this->organization->addMember($admin, BillingRole::Admin);
    $this->organization->addMember($this->user, BillingRole::Billing);

    $this->organization->updateMemberRole($this->user, BillingRole::Member, actor: $admin);

    expect($this->organization->membershipFor($this->user)->role)->toBe('member');
});

it('refuses a guarded removal of a role missing from membership.roles, naming the key', function () {
    config()->set('membership.guards.prevent_role_escalation', true);
    $admin = User::create(['name' => 'Admin']);
    $this->organization->addMember($admin, BillingRole::Admin);
    $this->organization->addMember($this->user, BillingRole::Billing);

    expect(fn () => $this->organization->removeMember($this->user, actor: $admin))
        ->toThrow(UnsupportedRoleHierarchyException::class, 'membership.roles');

    expect($this->organization->hasMember($this->user))->toBeTrue();
});

it('allows a guarded removal once the role has a level in membership.roles', function () {
    config()->set('membership.guards.prevent_role_escalation', true);
    config()->set('membership.roles.billing', 20);
    $admin = User::create(['name' => 'Admin']);
    $this->organization->addMember($admin, BillingRole::Admin);
    $this->organization->addMember($this->user, BillingRole::Billing);

    $this->organization->removeMember($this->user, actor: $admin);

    expect($this->organization->hasMember($this->user))->toBeFalse();
});
