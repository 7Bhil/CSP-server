<?php

namespace App\Actions\Auth;

use App\Models\Utilisateur;
use Laravel\Sanctum\PersonalAccessToken;

class ChangeOwnPassword
{
    public function execute(Utilisateur $user, string $newPassword): void
    {
        $user->mot_de_passe = $newPassword;
        $user->doit_changer_mot_de_passe = false;
        $user->save();

        $currentToken = $user->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        }
    }
}
