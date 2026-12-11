<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DevAuthSeeder extends Seeder
{
    /**
     * Crée des utilisateurs de test pour vérifier les cas d'authentification dans Insomnia.
     */
    public function run(): void
    {
        $accounts = [
            [
                'login' => 'test@example.com',
                'name' => 'Utilisateur Test',
                'email' => 'test@example.com',
                'password' => 'Password123!',
                'must_change_password' => false,
                'is_suspended' => false,
            ],
            [
                'login' => '+2290197000000',
                'name' => 'Utilisateur Téléphone',
                'email' => null,
                'password' => 'Password123!',
                'must_change_password' => false,
                'is_suspended' => false,
            ],
            [
                'login' => 'firstlogin@example.com',
                'name' => 'Première Connexion',
                'email' => 'firstlogin@example.com',
                'password' => 'Password123!',
                'must_change_password' => true,
                'is_suspended' => false,
            ],
            [
                'login' => 'suspended@example.com',
                'name' => 'Compte Suspendu',
                'email' => 'suspended@example.com',
                'password' => 'Password123!',
                'must_change_password' => false,
                'is_suspended' => true,
            ],
        ];

        foreach ($accounts as $account) {
            User::updateOrCreate(
                ['login' => $account['login']],
                $account,
            );
        }
    }
}
