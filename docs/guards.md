# Guards

How to switch on the protections against removing the last owner, self demotion and role escalation.

Guards are set in `config/membership.php`:

```php
'guards' => [
    'prevent_removing_last_owner' => true,   // on by default
    'prevent_removing_last_admin' => false,
    'prevent_self_demotion' => false,
    'prevent_role_escalation' => false,
],
```

**Without an `$actor`, the actor guards (`prevent_self_demotion` and `prevent_role_escalation`) do not run.** The call is treated as a system operation (a seeder, a console command, a job) and is allowed. Pass the current user whenever there is one:

```php
$organization->updateMemberRole(
    member: $user,
    role: OrganizationRole::Member,
    actor: $currentUser,
);
```

Map `RoleEscalationException` and `SelfDemotionException` to a 403 response in your exception handler, as you would any authorization failure.

## Last owner and last admin

`prevent_removing_last_owner` and `prevent_removing_last_admin` refuse a removal or role change that would leave the entity without an owner or an admin. Moving to another role of the same set is allowed. They count inside the same transaction as the change.

## Self demotion

`prevent_self_demotion` refuses a role change that lowers the actor's own role.

## Role escalation

`prevent_role_escalation` throws `RoleEscalationException` when:

- the actor is not a member of the entity and adds, changes or removes anyone. The actor is checked before anything about the target is read, so an outsider learns nothing about who is a member.
- the actor adds a member, or changes a member's role, to a role above their own.
- the actor changes the role of, or removes, a member whose current role is above their own. An actor acting on their own membership is not compared with it.

A role change ranks the actor, the member's current role and the new role on one scale. That scale is the new role's enum if it is a `MembershipRole`, otherwise `membership.roles`. A removal has no new role, so it ranks from `membership.roles`.

With this guard on, the actor's role and the removed member's role both need a level there, enum or not. A role without one throws `UnsupportedRoleHierarchyException` naming the key. If your enum declares a role that `membership.roles` does not list, add it there.
