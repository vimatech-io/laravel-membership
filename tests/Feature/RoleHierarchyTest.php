<?php

declare(strict_types=1);

use Vimatech\Membership\Exceptions\RoleEscalationException;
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
