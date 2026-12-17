<?php

declare(strict_types=1);

use Vimatech\Membership\Exceptions\RoleEscalationException;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    config()->set('membership.guards.prevent_role_escalation', true);

    $this->organization = Organization::create(['name' => 'Acme']);
    $this->owner = User::create(['name' => 'Owner']);
    $this->admin = User::create(['name' => 'Admin']);
    $this->member = User::create(['name' => 'Member']);
    $this->outsider = User::create(['name' => 'Outsider']);

    $this->organization->addMember($this->owner, 'owner');
    $this->organization->addMember($this->admin, 'admin');
    $this->organization->addMember($this->member, 'member');
});

function roleIn(Organization $organization, User $user): ?string
{
    return $organization->memberships()->forMember($user)->value('role');
}

it('refuses a role change by an actor who is not a member of the entity', function () {
    expect(fn () => $this->organization->updateMemberRole($this->member, 'admin', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');

    expect(roleIn($this->organization, $this->member))->toBe('member');
});

it('refuses a role change by an actor who is a member of another entity only', function () {
    $otherTenant = Organization::create(['name' => 'Other']);
    $otherTenant->addMember($this->outsider, 'owner');

    expect(fn () => $this->organization->updateMemberRole($this->member, 'admin', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class);

    expect(roleIn($this->organization, $this->member))->toBe('member');
});

it('refuses a demotion of a member who outranks the actor', function () {
    $secondOwner = User::create(['name' => 'Second owner']);
    $this->organization->addMember($secondOwner, 'owner');

    expect(fn () => $this->organization->updateMemberRole($secondOwner, 'member', actor: $this->admin))
        ->toThrow(RoleEscalationException::class, 'outranks');

    expect(roleIn($this->organization, $secondOwner))->toBe('owner');
});

it('lets an actor change the role of a member of the same rank', function () {
    $otherAdmin = User::create(['name' => 'Other admin']);
    $this->organization->addMember($otherAdmin, 'admin');

    $this->organization->updateMemberRole($otherAdmin, 'member', actor: $this->admin);

    expect(roleIn($this->organization, $otherAdmin))->toBe('member');
});

it('refuses to add a member with a role above the actor', function () {
    $newcomer = User::create(['name' => 'Newcomer']);

    expect(fn () => $this->organization->addMember($newcomer, 'owner', actor: $this->admin))
        ->toThrow(RoleEscalationException::class);

    expect($this->organization->hasMember($newcomer))->toBeFalse();
});

it('refuses to add a member on behalf of an actor who is not a member', function () {
    $newcomer = User::create(['name' => 'Newcomer']);

    expect(fn () => $this->organization->addMember($newcomer, 'member', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');

    expect($this->organization->hasMember($newcomer))->toBeFalse();
});

it('lets an actor add a member up to their own role', function () {
    $newcomer = User::create(['name' => 'Newcomer']);

    $this->organization->addMember($newcomer, 'admin', actor: $this->admin);

    expect(roleIn($this->organization, $newcomer))->toBe('admin');
});

it('refuses the removal of a member who outranks the actor', function () {
    $secondOwner = User::create(['name' => 'Second owner']);
    $this->organization->addMember($secondOwner, 'owner');

    expect(fn () => $this->organization->removeMember($secondOwner, actor: $this->admin))
        ->toThrow(RoleEscalationException::class, 'outranks');

    expect($this->organization->hasMember($secondOwner))->toBeTrue();
});

it('refuses a removal by an actor who is not a member', function () {
    expect(fn () => $this->organization->removeMember($this->member, actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');

    expect($this->organization->hasMember($this->member))->toBeTrue();
});

it('lets a member leave on their own', function () {
    $this->organization->removeMember($this->member, actor: $this->member);

    expect($this->organization->hasMember($this->member))->toBeFalse();
});

it('does not check the hierarchy when no actor is given', function () {
    $newcomer = User::create(['name' => 'Newcomer']);

    $this->organization->addMember($newcomer, 'owner');
    $this->organization->updateMemberRole($this->member, 'admin');
    $this->organization->removeMember($newcomer);

    expect(roleIn($this->organization, $this->member))->toBe('admin')
        ->and($this->organization->hasMember($newcomer))->toBeFalse();
});

it('does not check the hierarchy when the guard is disabled', function () {
    config()->set('membership.guards.prevent_role_escalation', false);
    $newcomer = User::create(['name' => 'Newcomer']);

    $this->organization->addMember($newcomer, 'owner', actor: $this->outsider);
    $this->organization->updateMemberRole($this->owner, 'member', actor: $this->admin);

    expect(roleIn($this->organization, $newcomer))->toBe('owner')
        ->and(roleIn($this->organization, $this->owner))->toBe('member');
});

it('lets a member whose role has no configured level leave on their own', function () {
    $viewer = User::create(['name' => 'Viewer']);
    $this->organization->addMember($viewer, 'viewer');

    $this->organization->removeMember($viewer, actor: $viewer);

    expect($this->organization->hasMember($viewer))->toBeFalse();
});

it('refuses a self-promotion above the actor role', function () {
    expect(fn () => $this->organization->updateMemberRole($this->member, 'admin', actor: $this->member))
        ->toThrow(RoleEscalationException::class);
});

it('does not tell an outsider who is already a member', function () {
    expect(fn () => $this->organization->addMember($this->member, 'member', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');
});

it('does not tell an outsider who is not a member', function () {
    $stranger = User::create(['name' => 'Stranger']);

    expect(fn () => $this->organization->removeMember($stranger, actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');

    expect(fn () => $this->organization->updateMemberRole($stranger, 'member', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');
});

it('does not return a membership to an outsider who guesses its current role', function () {
    expect(fn () => $this->organization->updateMemberRole($this->owner, 'owner', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');
});

it('does not return the membership of a member who outranks the actor', function () {
    expect(fn () => $this->organization->updateMemberRole($this->owner, 'owner', actor: $this->admin))
        ->toThrow(RoleEscalationException::class, 'outranks');
});

it('refuses an actor who adds themselves as the first member of a new entity', function () {
    $entity = Organization::create(['name' => 'New']);

    expect(fn () => $entity->addMember($this->outsider, 'owner', actor: $this->outsider))
        ->toThrow(RoleEscalationException::class, 'not a member');

    $entity->addMember($this->outsider, 'owner');

    expect(roleIn($entity, $this->outsider))->toBe('owner');
});
