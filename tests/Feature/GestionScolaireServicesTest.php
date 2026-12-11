<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\ProfilEtablissement;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\AnneeScolaireService;
use App\Services\InscriptionService;
use App\Services\ProfilEtablissementService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesEtPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GestionScolaireServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_profil_etablissement_ne_cree_qu_une_seule_ligne(): void
    {
        $service = app(ProfilEtablissementService::class);

        $premier = $service->enregistrer(['nom' => 'Collège Alpha', 'slogan' => 'Savoir et Rigueur']);
        $second = $service->enregistrer(['nom' => 'Collège Alpha Plus', 'slogan' => 'Excellence']);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1, ProfilEtablissement::query()->count());
        $this->assertSame('Collège Alpha Plus', $service->obtenir()?->nom);
    }

    public function test_une_seule_annee_scolaire_active_a_la_fois_et_historique_conserve(): void
    {
        $service = app(AnneeScolaireService::class);

        $annee1 = $service->creer('2025-2026', CarbonImmutable::parse('2025-09-01'), CarbonImmutable::parse('2026-06-30'));
        $annee2 = $service->creer('2026-2027', CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2027-06-30'));

        $service->activer($annee1);
        $this->assertTrue($annee1->fresh()->estActive());

        $niveau = Niveau::query()->create(['code' => '6EME', 'nom' => '6ème', 'ordre' => 1]);
        $classe1 = Classe::query()->create([
            'annee_scolaire_id' => $annee1->id,
            'niveau_id' => $niveau->id,
            'nom' => '6ème A',
        ]);
        $eleve = Eleve::query()->create([
            'matricule' => 'EL-100',
            'prenom' => 'Fatou',
            'nom' => 'Sow',
            'date_naissance' => '2014-03-15',
            'sexe' => 'F',
        ]);
        $inscription = app(InscriptionService::class)->inscrire($eleve, $annee1, $classe1);

        $service->activer($annee2);

        $this->assertTrue($annee1->fresh()->estCloturee());
        $this->assertTrue($annee2->fresh()->estActive());
        $this->assertSame(1, AnneeScolaire::active()->count());

        // L'historique de l'année clôturée est conservé
        $this->assertDatabaseHas('inscriptions', ['id' => $inscription->id]);
        $this->assertDatabaseHas('classes', ['id' => $classe1->id]);
    }

    public function test_creation_annee_scolaire_refuse_dates_incoherentes(): void
    {
        $service = app(AnneeScolaireService::class);

        $this->expectException(DomainException::class);
        $service->creer('2026-2027', CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-08-01'));
    }

    public function test_affectation_enseignant_exige_role_spatie_et_matiere_classe(): void
    {
        $this->seed(RolesEtPermissionsSeeder::class);

        $service = app(AffectationService::class);
        $annee = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '4EME', 'nom' => '4ème', 'ordre' => 3]);
        $classe = Classe::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'nom' => '4ème B',
        ]);
        $matiere = Matiere::query()->create(['nom' => 'Physique', 'code' => 'PHY']);

        $nonEnseignant = Utilisateur::factory()->create();
        $nonEnseignant->assignRole('Élève');

        try {
            $service->affecterEnseignant($nonEnseignant, $classe, $matiere);
            $this->fail('Une exception était attendue pour un utilisateur sans rôle Enseignant.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Enseignant', $e->getMessage());
        }

        $enseignant = Utilisateur::factory()->create();
        $enseignant->assignRole('Enseignant');

        try {
            $service->affecterEnseignant($enseignant, $classe, $matiere);
            $this->fail('Une exception était attendue si la matière n\'est pas associée à la classe.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('associée', $e->getMessage());
        }

        $service->associerMatiereAClasse($classe, $matiere, 3.5);
        $affectation = $service->affecterEnseignant($enseignant, $classe, $matiere);

        $this->assertDatabaseHas('affectations_enseignants', ['id' => $affectation->id]);
    }

    public function test_inscription_verifie_classe_annee_et_tracabilite_statut(): void
    {
        $service = app(InscriptionService::class);
        $admin = Utilisateur::factory()->create();

        $annee1 = AnneeScolaire::query()->create([
            'libelle' => '2025-2026',
            'date_debut' => '2025-09-01',
            'date_fin' => '2026-06-30',
            'statut' => AnneeScolaire::STATUT_CLOTUREE,
        ]);
        $annee2 = AnneeScolaire::query()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'statut' => AnneeScolaire::STATUT_ACTIVE,
        ]);
        $niveau = Niveau::query()->create(['code' => '3EME', 'nom' => '3ème', 'ordre' => 4]);
        $classeAnnee1 = Classe::query()->create([
            'annee_scolaire_id' => $annee1->id,
            'niveau_id' => $niveau->id,
            'nom' => '3ème A',
        ]);
        $eleve = Eleve::query()->create([
            'matricule' => 'EL-200',
            'prenom' => 'Moussa',
            'nom' => 'Ndiaye',
            'date_naissance' => '2012-07-20',
            'sexe' => 'M',
        ]);

        try {
            $service->inscrire($eleve, $annee2, $classeAnnee1);
            $this->fail('Une exception était attendue pour une classe d\'une autre année scolaire.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('année scolaire', $e->getMessage());
        }

        $inscription = $service->inscrire($eleve, $annee1, $classeAnnee1);
        $modifiee = $service->changerStatut($inscription, Inscription::STATUT_INACTIVE, $admin, 'Changement d\'établissement');

        $this->assertSame(Inscription::STATUT_INACTIVE, $modifiee->statut);
        $this->assertSame($admin->id, $modifiee->statut_modifie_par);
        $this->assertNotNull($modifiee->statut_modifie_le);
    }
}
