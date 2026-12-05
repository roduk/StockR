<?php

namespace App\Auth;

/** Local accounts or the directory, as STOCKR_AUTH says. */
class AuthMode
{
    public static function ldap(): bool
    {
        return config('stockr.auth') === 'ldap';
    }

    public static function local(): bool
    {
        return ! static::ldap();
    }
}
