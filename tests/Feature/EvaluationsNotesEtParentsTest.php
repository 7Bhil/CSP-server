<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\NotificationUtilisateur;
use App\Models\Periode;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\EvaluationNoteService;
use App\Services\InscriptionService;
use App\Services\NotificationUtilisateurService;
use App\Services\TuteurLegalService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesEtPermissionsSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class EvaluationsNotesEtParentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workflow_evaluation_notes_permissions_spatie_et_journal_activites(): void
    {
        $this->seed(RolesEtPermissionsSeeder::class);

        $annee = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $periode = Periode::query()->create([
            'annee_scolaire_id' => $annee->id,
            'nom' => 'Trimestre 1',
            'ordre' => 1,
            'date_debut' => '2026-09-01',
            'date_fin' => '2026-12-15',
            'statut' => Periode::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '2NDE', 'nom' => 'Seconde', 'ordre' => 5]);
        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '2nde S',
        ]);
        $autreClasse = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '2nde L',
        ]);
        $matiere = Matiere::query()->create(['nom' => 'Français', 'code' => 'FR']);

        $enseignant = Utilisateur::factory()->create();
        $enseignant->assignRole('Enseignant');

        $responsable = Utilisateur::factory()->create();
        $responsable->assignRole('Responsable pédagogique');

        $affectationService = app(AffectationService::class);
        $affectationService->associerMatiereAClasse($classe, $matiere, 2.0);
        $affectationService->affecterEnseignant($enseignant, $classe, $matiere);

        $eleve1 = Eleve::query()->create([
            'matricule' => 'EL-301',
            'prenom' => 'Koffi',
            'nom' => 'Mensah',
            'date_naissance' => '2010-02-10',
            'sexe' => 'M',
        ]);
        $eleve2 = Eleve::query()->create([
            'matricule' => 'EL-302',
            'prenom' => 'Sira',
            'nom' => 'Traoré',
            'date_naissance' => '2010-08-19',
            'sexe' => 'F',
        ]);

        $inscriptionService = app(InscriptionService::class);
        $inscriptionClasse = $inscriptionService->inscrire($eleve1, $annee, $classe);
        $inscriptionAutreClasse = $inscriptionService->inscrire($eleve2, $annee, $autreClasse);

        $evalService = app(EvaluationNoteService::class);
        $evaluation = $evalService->creerEvaluation(
            $classe,
            $matiere,
            $periode,
            $enseignant,
            'Composition',
            'Composition 1',
            CarbonImmutable::parse('2026-11-10')
        );

        // Une inscription d'une autre classe est refusée
        try {
            $evalService->saisirNote($evaluation, $inscriptionAutreClasse, 14.0);
            $this->fail('Une exception était attendue pour une inscription d\'une autre classe.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('classe', $e->getMessage());
        }

        // Absence gérée sans attribuer 0 automatiquement
        $noteAbsence = $evalService->saisirNote($evaluation, $inscriptionClasse, 10.0, true, 'Absence justifiée');
        $this->assertTrue($noteAbsence->est_absent);
        $this->assertNull($noteAbsence->valeur);

        // Saisie d'une note valide avec demande de vérification
        $noteValide = $evalService->saisirNote($evaluation, $inscriptionClasse, 15.5, false, 'Bon travail', true);
        $this->assertFalse($noteValide->est_absent);
        $this->assertSame('15.50', $noteValide->valeur);
        $this->assertTrue($noteValide->necessite_verification);

        // Soumission par l'enseignant
        $evaluation = $evalService->soumettre($evaluation, $enseignant);
        $this->assertSame(Evaluation::STATUT_SOUMISE, $evaluation->statut);

        // Un enseignant ne peut pas confirmer ses propres notes
        try {
            $evalService->confirmer($evaluation, $enseignant);
            $this->fail('Un enseignant ne doit pas pouvoir confirmer une évaluation.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('permission', $e->getMessage());
        }

        // Confirmation par le responsable pédagogique
        $evaluation = $evalService->confirmer($evaluation, $responsable);
        $this->assertSame(Evaluation::STATUT_CONFIRMEE, $evaluation->statut);
        $this->assertSame($responsable->id, $evaluation->confirme_par);
        $this->assertNotNull($evaluation->confirme_le);

        // Nouvelle version incrémente le compteur
        $evaluation = $evalService->creerNouvelleVersion($evaluation, $responsable);
        $this->assertSame(2, $evaluation->version);
        $this->assertSame(Evaluation::STATUT_BROUILLON, $evaluation->statut);

        // Spatie Activitylog a bien journalisé les opérations
        $this->assertGreaterThan(0, Activity::query()->count());
    }

    public function test_consultation_notes_parent_et_deduplication_notifications(): void
    {
        $this->seed(RolesEtPermissionsSeeder::class);

        $parentLie = Utilisateur::factory()->create();
        $parentLie->assignRole('Parent');

        $autreParent = Utilisateur::factory()->create();
        $autreParent->assignRole('Parent');

        $eleve = Eleve::query()->create([
            'matricule' => 'EL-401',
            'prenom' => 'Yasmine',
            'nom' => 'Bâ',
            'date_naissance' => '2013-04-05',
            'sexe' => 'F',
        ]);

        $tuteurService = app(TuteurLegalService::class);
        $tuteurService->lierParent($parentLie, $eleve, 'Mère');

        $consultation = $tuteurService->enregistrerConsultationNotes($parentLie, $eleve);
        $this->assertSame($parentLie->id, $consultation->utilisateur_id);

        try {
            $tuteurService->enregistrerConsultationNotes($autreParent, $eleve);
            $this->fail('Un parent non lié ne doit pas pouvoir consulter les notes de cet élève.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('lié', $e->getMessage());
        }

        $notifService = app(NotificationUtilisateurService::class);
        $n1 = $notifService->envoyer(
            $parentLie,
            'notes_publiees',
            'Notes disponibles',
            'Les notes du trimestre sont disponibles.',
            ['eleve_id' => $eleve->id],
            'notes_publiees_eleve_'.$eleve->id.'_p1'
        );
        $n2 = $notifService->envoyer(
            $parentLie,
            'notes_publiees',
            'Notes disponibles',
            'Les notes du trimestre sont disponibles.',
            ['eleve_id' => $eleve->id],
            'notes_publiees_eleve_'.$eleve->id.'_p1'
        );

        $this->assertSame($n1->id, $n2->id);
        $this->assertSame(1, NotificationUtilisateur::query()->where('utilisateur_id', $parentLie->id)->count());

        $eleveUtilisateur = Utilisateur::factory()->create();
        $eleveUtilisateur->assignRole('Élève');
        $this->assertCount(0, $eleveUtilisateur->getAllPermissions());
    }
}
