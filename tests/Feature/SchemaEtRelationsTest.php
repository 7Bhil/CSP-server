<?php

namespace Tests\Feature;

use App\Models\AffectationEnseignant;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ConsultationNoteParent;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\MatiereClasse;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\NotificationUtilisateur;
use App\Models\Periode;
use App\Models\ProfilEtablissement;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use Database\Seeders\RolesEtPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaEtRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_toutes_les_tables_metier_et_spatie_existent(): void
    {
        $tablesAttendues = [
            'utilisateurs',
            'profils_etablissement',
            'niveaux',
            'annees_scolaires',
            'periodes',
            'matieres',
            'classes',
            'matieres_classes',
            'affectations_enseignants',
            'eleves',
            'tuteurs_legaux',
            'inscriptions',
            'evaluations',
            'notes',
            'consultations_notes_parents',
            'notifications_utilisateurs',
            'roles',
            'permissions',
            'model_has_roles',
            'model_has_permissions',
            'role_has_permissions',
            'activity_log',
        ];

        foreach ($tablesAttendues as $table) {
            $this->assertTrue(Schema::hasTable($table), "La table {$table} est manquante.");
        }
    }

    public function test_relations_eloquent_principales_fonctionnent(): void
    {
        $this->seed(RolesEtPermissionsSeeder::class);

        $niveau1 = Niveau::query()->create(['code' => '6EME', 'nom' => '6ème', 'ordre' => 1]);
        $niveau2 = Niveau::query()->create(['code' => '5EME', 'nom' => '5ème', 'ordre' => 2]);
        $niveau1->update(['niveau_suivant_id' => $niveau2->id]);

        $this->assertTrue($niveau1->fresh()->niveauSuivant->is($niveau2));
        $this->assertTrue($niveau2->niveauxPrecedents->contains($niveau1));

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

        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau1->id,
            'nom' => '6ème A',
        ]);

        $matiere = Matiere::query()->create(['nom' => 'Mathématiques', 'code' => 'MATH']);

        MatiereClasse::query()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 4.00,
        ]);

        $enseignant = Utilisateur::factory()->create(['identifiant_connexion' => '  Prof.DUPONT  ']);
        $enseignant->assignRole('Enseignant');

        $this->assertSame('prof.dupont', $enseignant->identifiant_connexion);

        AffectationEnseignant::query()->create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
        ]);

        $eleve = Eleve::query()->create([
            'matricule' => 'EL-2026-001',
            'prenom' => 'Amina',
            'nom' => 'Diallo',
            'date_naissance' => '2014-05-10',
            'sexe' => 'F',
        ]);

        $parent = Utilisateur::factory()->create();
        $parent->assignRole('Parent');

        TuteurLegal::query()->create([
            'eleve_id' => $eleve->id,
            'utilisateur_id' => $parent->id,
            'lien_parente' => 'Mère',
        ]);

        $inscription = Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
            'statut' => Inscription::STATUT_ACTIVE,
        ]);

        $evaluation = Evaluation::query()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'periode_id' => $periode->id,
            'enseignant_id' => $enseignant->id,
            'type' => 'Devoir',
            'titre' => 'Devoir 1',
            'date_evaluation' => '2026-10-15',
            'statut' => Evaluation::STATUT_CONFIRMEE,
        ]);

        $note = Note::query()->create([
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscription->id,
            'valeur' => 16.50,
            'est_absent' => false,
        ]);

        ConsultationNoteParent::query()->create([
            'utilisateur_id' => $parent->id,
            'eleve_id' => $eleve->id,
            'derniere_consultation_le' => now(),
        ]);

        NotificationUtilisateur::query()->create([
            'utilisateur_id' => $parent->id,
            'type' => 'note_publiee',
            'titre' => 'Nouvelle note',
            'contenu' => 'Une note a été publiée.',
        ]);

        ProfilEtablissement::query()->create(['nom' => 'Lycée d\'Excellence']);

        $this->assertTrue($annee->periodes->contains($periode));
        $this->assertTrue($classe->matieres->contains($matiere));
        $this->assertTrue($classe->enseignants->contains($enseignant));
        $this->assertTrue($eleve->parents->contains($parent));
        $this->assertTrue($inscription->notes->contains($note));
        $this->assertTrue($note->evaluation->is($evaluation));
        $this->assertSame(1, $parent->notificationsUtilisateurs()->count());
        $this->assertSame(1, $parent->consultationsNotes()->count());
    }

    public function test_contraintes_unicite_et_protection_suppression_historique(): void
    {
        $annee = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '6EME', 'nom' => '6ème', 'ordre' => 1]);
        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '6ème A',
        ]);
        $eleve = Eleve::query()->create([
            'matricule' => 'EL-001',
            'prenom' => 'Jean',
            'nom' => 'Dupont',
            'date_naissance' => '2014-01-01',
            'sexe' => 'M',
        ]);

        Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
        ]);

        // Unicité eleve_id + annee_scolaire_id
        $this->expectException(QueryException::class);
        Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_suppression_physique_annee_scolaire_bloquee_si_donnees_historiques(): void
    {
        $annee = AnneeScolaire::query()->create([
            'libelle' => '2025-2026',
            'date_debut' => '2025-09-01',
            'date_fin' => '2026-06-30',
            'statut' => AnneeScolaire::STATUT_CLOTUREE,
        ]);
        $niveau = Niveau::query()->create(['code' => '5EME', 'nom' => '5ème', 'ordre' => 2]);

        Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '5ème A',
        ]);

        $this->expectException(QueryException::class);
        $annee->delete();
    }
}
