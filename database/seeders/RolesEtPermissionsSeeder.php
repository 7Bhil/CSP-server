<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesEtPermissionsSeeder extends Seeder
{
    /**
     * Liste des permissions métier de l'application.
     *
     * @var list<string>
     */
    public const PERMISSIONS = [
        'gerer utilisateurs',
        'gerer niveaux',
        'gerer annees scolaires',
        'gerer periodes',
        'gerer classes',
        'gerer matieres',
        'gerer enseignants',
        'gerer eleves',
        'gerer inscriptions',
        'creer evaluations',
        'saisir notes',
        'soumettre notes',
        'confirmer notes',
        'consulter resultats',
        'consulter notes enfants',
        'gerer notifications',
        'consulter journal activites',
    ];

    /**
     * Définition des rôles fonctionnels et de leurs permissions.
     *
     * @var array<string, list<string>>
     */
    public const ROLES_ET_PERMISSIONS = [
        'Administrateur' => self::PERMISSIONS,
        'Responsable pédagogique' => [
            'gerer niveaux',
            'gerer annees scolaires',
            'gerer periodes',
            'gerer classes',
            'gerer matieres',
            'gerer enseignants',
            'gerer eleves',
            'gerer inscriptions',
            'creer evaluations',
            'saisir notes',
            'soumettre notes',
            'confirmer notes',
            'consulter resultats',
            'gerer notifications',
            'consulter journal activites',
        ],
        'Enseignant' => [
            'creer evaluations',
            'saisir notes',
            'soumettre notes',
            'consulter resultats',
            'gerer notifications',
        ],
        'Élève' => [],
        'Parent' => [
            'consulter notes enfants',
            'consulter resultats',
            'gerer notifications',
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLES_ET_PERMISSIONS as $roleNom => $permissions) {
            $role = Role::findOrCreate($roleNom, 'web');
            $role->syncPermissions($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
