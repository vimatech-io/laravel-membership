# Events

Which events the package dispatches, what they carry and when they fire.

| Event | When |
|-------|------|
| `MemberAdded` | After a member is added |
| `MemberRemoved` | After a member is removed |
| `MemberRoleUpdated` | After a member's role is changed |
| `OwnershipTransferred` | After ownership is transferred, once per demoted owner |

`MemberAdded`, `MemberRemoved` and `MemberRoleUpdated` carry the `Membership` and the optional `$actor`. `MemberRoleUpdated` also carries `$oldRole` and `$newRole`. `OwnershipTransferred` carries `$previousOwnerMembership`, `$newOwnerMembership` and `$actor`. If the entity had no owner, `$previousOwnerMembership` is the new owner's membership.

Events are dispatched after the transaction on the membership model's connection commits. That includes a transaction you opened on that connection around the call. If it rolls back, no event is dispatched.

A transaction of yours on another connection does not hold events back, and its rollback does not undo the membership write. Either way, a listener cannot cancel the change by throwing. Put any veto in your own validation before you call the package.
