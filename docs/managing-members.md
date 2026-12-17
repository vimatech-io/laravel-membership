# Managing members

How to add and remove members, change a role and transfer ownership.

## Add a member

```php
$organization->addMember($user, OrganizationRole::Owner);

// With metadata
$organization->addMember($user, OrganizationRole::Member, metadata: ['source' => 'invitation']);

// With invited_by
$organization->addMember($user, OrganizationRole::Member, invitedBy: $currentUser);

// On behalf of an actor (checked when prevent_role_escalation is on)
$organization->addMember($user, OrganizationRole::Member, actor: $currentUser);
```

With `prevent_role_escalation` on, the actor must already be a member of the entity. So add the first member of a new entity without an `actor:`:

```php
$organization->addMember($creator, OrganizationRole::Owner);
```

If a model listener vetoes the write (a `creating`, `saving` or `updating` listener returning `false`), `addMember()` returns the unsaved membership and `MemberAdded` is not dispatched.

With soft deletes on, adding a member who was removed restores their row with the new role, `joined_at`, inviter and metadata. See [Soft deletes](https://github.com/vimatech-io/laravel-membership/blob/main/docs/soft-deletes.md).

With `'allow_multiple_owners' => false` (the default is `true`), adding a member with an owner role, or changing a member's role to one, throws `CannotAddMultipleOwnersException` if the entity already has an owner. A member who already holds an owner role can move to another one. Actions on one entity run one after the other (see [Concurrency](https://github.com/vimatech-io/laravel-membership/blob/main/docs/concurrency.md)), so two simultaneous additions cannot both pass.

## Remove a member

```php
$organization->removeMember($user);
$organization->removeMember($user, actor: $currentUser);
```

## Update a role

```php
$organization->updateMemberRole($user, OrganizationRole::Admin);
$organization->updateMemberRole($user, OrganizationRole::Admin, actor: $currentUser);
```

## Transfer ownership

```php
use Vimatech\Membership\Actions\TransferOwnership;

app(TransferOwnership::class)->execute($organization, $newOwner);
```

The new owner must already be a member. They get the first role of `membership.owner_roles`. Every other owner is demoted to the first role of `membership.admin_roles` that is not an owner role (`admin` by default). Transferring to a co-owner makes them the sole owner.

Before anything is written, `CannotTransferOwnershipException` is thrown if:

- the new owner is already the only owner,
- `membership.owner_roles` is empty,
- there is an owner to demote and `membership.admin_roles` has no role outside `membership.owner_roles`.

`MembershipNotFoundException` is thrown if the new owner is not a member.

The optional `actor:` argument only goes to `OwnershipTransferred`. The transfer does not check it against the role hierarchy, so authorize the call yourself first.
