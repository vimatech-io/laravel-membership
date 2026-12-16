<?php

declare(strict_types=1);

namespace Vimatech\Membership\Tests\Fixtures;

use Vimatech\Membership\Models\Membership;

class FillableMembership extends Membership
{
    protected $guarded = ['id'];

    protected $fillable = [
        'member_type', 'member_id', 'membershipable_type', 'membershipable_id',
        'role', 'joined_at', 'invited_by_type', 'invited_by_id', 'metadata',
    ];
}
