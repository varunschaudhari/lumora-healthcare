<?php

namespace App\Support;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;
use LogicException;

/**
 * The token store for invitation links (config/auth.php, "invitations"):
 * kept apart from password resets, valid 48 hours, usable once.
 */
final class Invitations
{
    public static function broker(): PasswordBroker
    {
        $broker = Password::broker('invitations');

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The invitations password broker is not configured.');
        }

        return $broker;
    }
}
