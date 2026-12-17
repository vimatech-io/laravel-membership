<?php

declare(strict_types=1);

namespace Vimatech\Membership\Tests\Fixtures;

use Vimatech\Membership\Models\Membership;

class KeyedMembership extends Membership
{
    public static int $keyedQueries = 0;

    protected function setKeysForSaveQuery($query)
    {
        static::$keyedQueries++;

        parent::setKeysForSaveQuery($query);

        return $query;
    }
}
