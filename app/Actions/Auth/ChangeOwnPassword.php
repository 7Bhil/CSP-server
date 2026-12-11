<?php

namespace App\Actions\Auth;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class ChangeOwnPassword
{
    public function execute(User $user, string $newPassword): void
    {
        $user->password = $newPassword;
        $user->must_change_password = false;
        $user->save();

        $currentToken = $user->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        }
    }
}
