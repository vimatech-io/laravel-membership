# Checking and querying

How to check a membership, list members and use the `Membership` scopes.

## Check membership

```php
// From entity side
$organization->hasMember($user);
$organization->isAdmin($user);
$organization->hasMemberWithRole($user, OrganizationRole::Owner);

// From member side
$user->isMemberOf($organization);
$user->hasRole($organization, OrganizationRole::Admin);
$user->hasAnyRole($organization, [OrganizationRole::Admin, OrganizationRole::Owner]);
$user->hasRoleAtLeast($organization, OrganizationRole::Member);
```

These lookups are cached until the request (or queue job) ends. Writing a `Membership` model (create, update, delete, restore, force delete) clears its entry, and a transaction rollback on any connection clears all of them. A bulk update or delete through the query builder fires no model event, so it clears nothing. Call `app(\Vimatech\Membership\Queries\FindMembership::class)->flush()` after one.

## Query members

```php
$organization->members();
$organization->membersWithRole(OrganizationRole::Admin);
$organization->admins();
$organization->owners();
```

## Query memberships from the member side

```php
$user->memberships()->get();
$user->membershipFor($organization);
$user->ownedMemberships()->get();
$user->adminMemberships()->get();
$user->membershipables();
```

## Scopes

```php
use Vimatech\Membership\Models\Membership;

Membership::forMember($user)->get();
Membership::forMembershipable($organization)->get();
Membership::withRole(OrganizationRole::Admin)->get();
Membership::withAnyRole([OrganizationRole::Admin, OrganizationRole::Owner])->get();
Membership::owners()->get();
Membership::admins()->get();
Membership::joined()->get();
Membership::recent()->get();
```
