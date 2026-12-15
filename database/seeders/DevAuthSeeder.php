<?php

namespace Database\Seeders;

use App\Models\Utilisateur;
use Illuminate\Database\Seeder;

class DevAuthSeeder extends Seeder
{
    /**
     * Crée des utilisateurs de test pour vérifier les cas d'authentification.
     */
    public function run(): void
    {
        $this->call(RolesEtPermissionsSeeder::class);

        $accounts = [
            [
                'identifiant_connexion' => 'kouassi',
                'prenom' => 'Samuel',
                'nom' => 'KOUASSI',
                'email' => 'admin@csp.bj',
                'telephone' => '+22901000001',
                'mot_de_passe' => 'Password123!',
                'doit_changer_mot_de_passe' => false,
                'statut' => Utilisateur::STATUT_ACTIF,
                'role' => 'Administrateur',
            ],
            [
                'identifiant_connexion' => 'hounsou',
                'prenom' => 'Clarisse',
                'nom' => 'HOUNSOU',
                'email' => 'enseignant@csp.bj',
                'telephone' => '+22901000002',
                'mot_de_passe' => 'Password123!',
                'doit_changer_mot_de_passe' => false,
                'statut' => Utilisateur::STATUT_ACTIF,
                'role' => 'Enseignant',
            ],
            [
                'identifiant_connexion' => 'sossou',
                'prenom' => 'Marthe',
                'nom' => 'SOSSOU',
                'email' => 'parent@csp.bj',
                'telephone' => '+22901000005',
                'mot_de_passe' => 'Password123!',
                'doit_changer_mot_de_passe' => false,
                'statut' => Utilisateur::STATUT_ACTIF,
                'role' => 'Parent',
            ],
            [
                'identifiant_connexion' => '+22901000006',
                'prenom' => 'Pascal',
                'nom' => 'DOSSOU',
                'email' => null,
                'telephone' => '+22901000006',
                'mot_de_passe' => 'Password123!',
                'doit_changer_mot_de_passe' => true,
                'statut' => Utilisateur::STATUT_ACTIF,
                'role' => 'Parent',
            ],
            [
                'identifiant_connexion' => 'suspended@example.com',
                'prenom' => 'Compte',
                'nom' => 'Suspendu',
                'email' => 'suspended@example.com',
                'telephone' => null,
                'mot_de_passe' => 'Password123!',
                'doit_changer_mot_de_passe' => false,
                'statut' => Utilisateur::STATUT_SUSPENDU,
                'role' => 'Parent',
            ],
        ];

        foreach ($accounts as $account) {
            $role = $account['role'];
            unset($account['role']);

            $user = Utilisateur::updateOrCreate(
                ['identifiant_connexion' => $account['identifiant_connexion']],
                $account,
            );
            $user->syncRoles([$role]);
        }
    }
}
