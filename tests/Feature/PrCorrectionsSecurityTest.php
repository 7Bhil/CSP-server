<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Periode;
use App\Models\User;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\EvaluationNoteService;
use App\Services\InscriptionService;
use App\Services\NotificationUtilisateurService;
use App\Services\ProfilEtablissementService;
use Database\Seeders\RolesEtPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrCorrectionsSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesEtPermissionsSeeder::class);
    }

    public function test_suspension_revoque_tous_les_jetons_du_compte(): void
    {
        $user = User::factory()->create(['is_suspended' => false]);
        $token1 = $user->createToken('device-1')->plainTextToken;
        $user->createToken('device-2');

        $this->assertSame(2, $user->tokens()->count());

        $user->update(['is_suspended' => true]);

        $this->withToken($token1)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_saisie_note_bloquee_apres_soumission_et_reouverture_bloquee_sur_brouillon(): void
    {
        $enseignant = Utilisateur::factory()->create();
        $enseignant->assignRole('Enseignant');
        $admin = Utilisateur::factory()->create();
        $admin->assignRole('Administrateur');

        $annee = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-14',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '3E', 'nom' => '3ème', 'ordre' => 4]);
        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '3ème A',
        ]);
        $periode = Periode::query()->create([
            'annee_scolaire_id' => $annee->id,
            'nom' => 'Trimestre 1',
            'ordre' => 1,
            'date_debut' => '2026-09-14',
            'date_fin' => '2026-12-20',
            'statut' => Periode::STATUT_ACTIVE,
        ]);
        $matiere = Matiere::query()->create(['code' => 'MATH', 'nom' => 'Mathématiques']);
        $eleve = Eleve::query()->create([
            'matricule' => 'CSP-TEST-001',
            'prenom' => 'Aïcha',
            'nom' => 'SOSSOU',
            'date_naissance' => '2012-04-14',
            'sexe' => 'F',
        ]);
        $inscription = Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
            'statut' => Inscription::STATUT_ACTIVE,
        ]);

        $affectationService = app(AffectationService::class);
        $affectationService->associerMatiereAClasse($classe, $matiere, 4);
        $affectationService->affecterEnseignant($enseignant, $classe, $matiere);

        $evalService = app(EvaluationNoteService::class);
        $evaluation = $evalService->creerEvaluation(
            $classe,
            $matiere,
            $periode,
            $enseignant,
            'devoir',
            'Devoir n°1',
            now(),
        );

        // Réouverture refusée sur brouillon
        try {
            $evalService->creerNouvelleVersion($evaluation, $admin);
            $this->fail('Un brouillon ne doit pas pouvoir être rouvert.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Soumission puis tentative d'édition de note bloquée
        $evalService->soumettre($evaluation, $enseignant);
        $this->expectException(DomainException::class);
        $evalService->saisirNote($evaluation->fresh(), $inscription, 14.5, false, null, false, 0, 20, $enseignant);
    }

    public function test_inscription_refuse_statut_invalide_et_coefficient_borne(): void
    {
        $admin = Utilisateur::factory()->create();
        $admin->assignRole('Administrateur');

        $annee = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-14',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '6E', 'nom' => '6ème', 'ordre' => 1]);
        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '6ème A',
        ]);
        $matiere = Matiere::query()->create(['code' => 'FR', 'nom' => 'Français']);
        $eleve = Eleve::query()->create([
            'matricule' => 'CSP-TEST-002',
            'prenom' => 'Kévin',
            'nom' => 'SOSSOU',
            'date_naissance' => '2015-08-22',
            'sexe' => 'M',
        ]);
        $inscription = app(InscriptionService::class)->inscrire($eleve, $annee, $classe, $admin);

        // Coefficient > 100 refusé
        try {
            app(AffectationService::class)->associerMatiereAClasse($classe, $matiere, 999.99, $admin);
            $this->fail('Un coefficient de 999.99 doit être refusé.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Statut arbitraire refusé
        $this->expectException(DomainException::class);
        app(InscriptionService::class)->changerStatut($inscription, 'statut_invente', $admin);
    }

    public function test_profil_etablissement_garantit_singleton_id_1(): void
    {
        $service = app(ProfilEtablissementService::class);
        $first = $service->enregistrer(['nom' => 'Complexe Scolaire Protestant']);
        $second = $service->enregistrer(['nom' => 'CSP Cotonou']);

        $this->assertSame(1, $first->id);
        $this->assertSame(1, $second->id);
        $this->assertSame('CSP Cotonou', $service->obtenir()?->nom);
    }

    public function test_deduplication_notification_isolee_par_utilisateur(): void
    {
        $u1 = Utilisateur::factory()->create();
        $u2 = Utilisateur::factory()->create();
        $service = app(NotificationUtilisateurService::class);

        $n1 = $service->envoyer($u1, 'info', 'Titre 1', 'Corps 1', null, 'cle-u1');
        $n1Dup = $service->envoyer($u1, 'info', 'Titre 1', 'Corps 1', null, 'cle-u1');
        $this->assertSame($n1->id, $n1Dup->id);

        // Un autre utilisateur avec sa propre clé ne reçoit jamais la notification de u1
        $n2 = $service->envoyer($u2, 'info', 'Titre 2', 'Corps 2', null, 'cle-u2');
        $this->assertNotSame($n1->id, $n2->id);
        $this->assertSame($u2->id, $n2->utilisateur_id);
    }
}
