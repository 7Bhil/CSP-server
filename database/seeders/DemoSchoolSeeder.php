<?php

namespace Database\Seeders;

use App\Models\AbsenceRetard;
use App\Models\AffectationEnseignant;
use App\Models\AnneeScolaire;
use App\Models\Annonce;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\MatiereClasse;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Periode;
use App\Models\ProfilEtablissement;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use App\Services\NotificationUtilisateurService;
use Illuminate\Database\Seeder;

class DemoSchoolSeeder extends Seeder
{
    /**
     * Peuple une base complète et réaliste du Complexe Scolaire Protestant (Bénin)
     * pour tester les 3 espaces (Admin, Enseignant, Parent) en conditions réelles.
     */
    public function run(): void
    {
        $this->call(DevAuthSeeder::class);

        // 1. Profil établissement (singleton id = 1)
        ProfilEtablissement::query()->updateOrCreate(
            ['id' => 1],
            [
                'nom' => 'Complexe Scolaire Protestant',
                'slogan' => 'Excellence académique, discipline et valeurs chrétiennes depuis 1962',
                'presentation' => [
                    'Le Complexe Scolaire Protestant accueille les élèves de la 6ème à la Terminale dans un cadre structuré, rigoureux et bienveillant.',
                    'Grâce au portail numérique, les parents suivent en temps réel les notes confirmées, les bulletins trimestriels et l’assiduité de leurs enfants.',
                ],
                'points_forts' => [
                    ['title' => 'Suivi transparent', 'text' => 'Notes vérifiées par la direction avant publication aux parents.'],
                    ['title' => 'Encadrement rigoureux', 'text' => 'Équipe pédagogique expérimentée de la 6ème en Terminale.'],
                    ['title' => 'Bulletins officiels A4', 'text' => 'Accès immédiat aux moyennes, rang et appréciations trimestrielles.'],
                ],
                'chiffres_cles' => [
                    ['label' => 'Niveaux', 'value' => '6ème → Tle'],
                    ['label' => 'Horaires secrétariat', 'value' => '08h00 - 17h00'],
                    ['label' => 'Notes sur', 'value' => '20'],
                ],
                'coordonnees' => [
                    'address' => 'Quartier Gbégamey, Cotonou, Bénin',
                    'phones' => ['+229 01 97 00 00 00', '+229 01 96 11 22 33'],
                    'email' => 'secretariat@college-protestant.bj',
                    'opening_hours' => 'Lundi au Vendredi : 08h00 - 17h00',
                ],
                'chemin_logo' => '/logo-college.jpg',
                'chemin_image_banniere' => '/hero-csp.webp',
            ],
        );

        // 2. Niveaux (6ème -> Terminale chaînés)
        $levelsSpec = [
            ['code' => '6E', 'nom' => '6ème', 'ordre' => 1],
            ['code' => '5E', 'nom' => '5ème', 'ordre' => 2],
            ['code' => '4E', 'nom' => '4ème', 'ordre' => 3],
            ['code' => '3E', 'nom' => '3ème', 'ordre' => 4],
            ['code' => '2NDE', 'nom' => '2nde', 'ordre' => 5],
            ['code' => '1ERE', 'nom' => '1ère', 'ordre' => 6],
            ['code' => 'TLE', 'nom' => 'Terminale', 'ordre' => 7],
        ];

        $levels = [];
        foreach ($levelsSpec as $spec) {
            $levels[$spec['code']] = Niveau::query()->updateOrCreate(['code' => $spec['code']], $spec);
        }

        $chain = ['6E' => '5E', '5E' => '4E', '4E' => '3E', '3E' => '2NDE', '2NDE' => '1ERE', '1ERE' => 'TLE'];
        foreach ($chain as $from => $to) {
            $levels[$from]->update(['niveau_suivant_id' => $levels[$to]->id]);
        }

        // 3. Année scolaire active 2026-2027 + 3 trimestres
        $year = AnneeScolaire::query()->updateOrCreate(
            ['libelle' => '2026-2027'],
            [
                'date_debut' => '2026-09-14',
                'date_fin' => '2027-06-30',
                'statut' => AnneeScolaire::STATUT_ACTIVE,
            ],
        );

        $t1 = Periode::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'ordre' => 1],
            ['nom' => 'Trimestre 1', 'date_debut' => '2026-09-14', 'date_fin' => '2026-12-20', 'statut' => Periode::STATUT_ACTIVE],
        );
        Periode::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'ordre' => 2],
            ['nom' => 'Trimestre 2', 'date_debut' => '2027-01-05', 'date_fin' => '2027-03-31', 'statut' => Periode::STATUT_PLANIFIEE],
        );
        Periode::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'ordre' => 3],
            ['nom' => 'Trimestre 3', 'date_debut' => '2027-04-12', 'date_fin' => '2027-06-30', 'statut' => Periode::STATUT_PLANIFIEE],
        );

        // 4. Matières
        $subjectsSpec = [
            'MATH' => 'Mathématiques',
            'FR' => 'Français',
            'PCT' => 'Physique-Chimie & Technologie',
            'SVT' => 'Sciences de la Vie et de la Terre',
            'ANG' => 'Anglais',
            'HG' => 'Histoire-Géographie',
        ];
        $subjects = [];
        foreach ($subjectsSpec as $code => $nom) {
            $subjects[$code] = Matiere::query()->updateOrCreate(['code' => $code], ['nom' => $nom]);
        }

        // 5. Classes
        $c6 = Classe::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'nom' => '6ème A'],
            ['niveau_id' => $levels['6E']->id],
        );
        $c3 = Classe::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'nom' => '3ème A'],
            ['niveau_id' => $levels['3E']->id],
        );
        $c2 = Classe::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'nom' => '2nde C'],
            ['niveau_id' => $levels['2NDE']->id],
        );
        $ct = Classe::query()->updateOrCreate(
            ['annee_scolaire_id' => $year->id, 'nom' => 'Terminale D'],
            ['niveau_id' => $levels['TLE']->id],
        );

        $coeffs = ['MATH' => 4, 'FR' => 3, 'PCT' => 3, 'SVT' => 2, 'ANG' => 2, 'HG' => 2];
        foreach ([$c6, $c3, $c2, $ct] as $classe) {
            foreach ($coeffs as $code => $coeff) {
                MatiereClasse::query()->updateOrCreate(
                    ['classe_id' => $classe->id, 'matiere_id' => $subjects[$code]->id],
                    ['coefficient' => $coeff],
                );
            }
        }

        // 6. Comptes utilisateurs
        $admin = Utilisateur::query()->where('identifiant_connexion', 'kouassi')->firstOrFail();
        $teacher1 = Utilisateur::query()->where('identifiant_connexion', 'hounsou')->firstOrFail();
        $parent1 = Utilisateur::query()->where('identifiant_connexion', 'sossou')->firstOrFail();

        $teacher2 = Utilisateur::query()->updateOrCreate(
            ['identifiant_connexion' => 'agbo'],
            [
                'prenom' => 'Marius',
                'nom' => 'AGBO',
                'email' => 'marius.agbo@csp.bj',
                'telephone' => '+22901000003',
                'mot_de_passe' => 'Password123!',
                'statut' => Utilisateur::STATUT_ACTIF,
                'doit_changer_mot_de_passe' => false,
            ],
        );
        $teacher2->syncRoles(['Enseignant']);

        // Affectations enseignants
        foreach ([
            [$teacher1, $c3, 'MATH'],
            [$teacher1, $c6, 'MATH'],
            [$teacher1, $c3, 'PCT'],
            [$teacher2, $c3, 'FR'],
            [$teacher2, $c6, 'FR'],
            [$teacher2, $c3, 'ANG'],
        ] as [$prof, $classe, $code]) {
            AffectationEnseignant::query()->firstOrCreate([
                'enseignant_id' => $prof->id,
                'classe_id' => $classe->id,
                'matiere_id' => $subjects[$code]->id,
            ]);
        }

        // 7. Élèves + Inscriptions + Tuteurs (fratrie pour Marthe SOSSOU : Aïcha en 3ème A, Kévin en 6ème A)
        $students3e = [
            ['CSP-2026-001', 'Aïcha', 'SOSSOU', '2012-04-14', 'F', $parent1, 'mother'],
            ['CSP-2026-002', 'Benoît', 'ADJOVI', '2012-01-22', 'M', null, null],
            ['CSP-2026-003', 'Chantal', 'GBEDJI', '2011-11-08', 'F', null, null],
            ['CSP-2026-004', 'David', 'KPODAR', '2012-07-19', 'M', null, null],
        ];

        $inscriptions3e = [];
        foreach ($students3e as [$mat, $prenom, $nom, $dob, $sex, $tuteur, $lien]) {
            $eleve = Eleve::query()->updateOrCreate(
                ['matricule' => $mat],
                ['prenom' => $prenom, 'nom' => $nom, 'date_naissance' => $dob, 'sexe' => $sex],
            );
            $inscriptions3e[$mat] = Inscription::query()->updateOrCreate(
                ['eleve_id' => $eleve->id, 'annee_scolaire_id' => $year->id],
                ['classe_id' => $c3->id, 'statut' => Inscription::STATUT_ACTIVE],
            );
            if ($tuteur !== null) {
                TuteurLegal::query()->updateOrCreate(
                    ['eleve_id' => $eleve->id, 'utilisateur_id' => $tuteur->id],
                    ['lien_parente' => $lien],
                );
            }
        }

        $kevin = Eleve::query()->updateOrCreate(
            ['matricule' => 'CSP-2026-005'],
            ['prenom' => 'Kévin', 'nom' => 'SOSSOU', 'date_naissance' => '2015-08-22', 'sexe' => 'M'],
        );
        $inscKevin = Inscription::query()->updateOrCreate(
            ['eleve_id' => $kevin->id, 'annee_scolaire_id' => $year->id],
            ['classe_id' => $c6->id, 'statut' => Inscription::STATUT_ACTIVE],
        );
        TuteurLegal::query()->updateOrCreate(
            ['eleve_id' => $kevin->id, 'utilisateur_id' => $parent1->id],
            ['lien_parente' => 'mother'],
        );

        // 8. Évaluations & Notes réalistes (Confirmées pour bulletins + 1 soumise à confirmer par admin)
        $evalMath1 = Evaluation::query()->updateOrCreate(
            ['classe_id' => $c3->id, 'matiere_id' => $subjects['MATH']->id, 'periode_id' => $t1->id, 'titre' => 'Devoir surveillé n°1'],
            [
                'enseignant_id' => $teacher1->id,
                'type' => 'devoir',
                'date_evaluation' => '2026-10-12',
                'statut' => Evaluation::STATUT_CONFIRMEE,
                'soumis_le' => now()->subDays(5),
                'confirme_le' => now()->subDays(4),
                'confirme_par' => $admin->id,
                'version' => 2,
            ],
        );
        $evalFr1 = Evaluation::query()->updateOrCreate(
            ['classe_id' => $c3->id, 'matiere_id' => $subjects['FR']->id, 'periode_id' => $t1->id, 'titre' => 'Composition de Français n°1'],
            [
                'enseignant_id' => $teacher2->id,
                'type' => 'composition',
                'date_evaluation' => '2026-10-20',
                'statut' => Evaluation::STATUT_CONFIRMEE,
                'soumis_le' => now()->subDays(3),
                'confirme_le' => now()->subDays(2),
                'confirme_par' => $admin->id,
                'version' => 2,
            ],
        );
        $evalPctSubmitted = Evaluation::query()->updateOrCreate(
            ['classe_id' => $c3->id, 'matiere_id' => $subjects['PCT']->id, 'periode_id' => $t1->id, 'titre' => 'Interrogation écrite PCT'],
            [
                'enseignant_id' => $teacher1->id,
                'type' => 'interrogation',
                'date_evaluation' => '2026-11-04',
                'statut' => Evaluation::STATUT_SOUMISE,
                'soumis_le' => now()->subDay(),
                'version' => 2,
            ],
        );
        $eval6eMath = Evaluation::query()->updateOrCreate(
            ['classe_id' => $c6->id, 'matiere_id' => $subjects['MATH']->id, 'periode_id' => $t1->id, 'titre' => 'Devoir de Mathématiques n°1'],
            [
                'enseignant_id' => $teacher1->id,
                'type' => 'devoir',
                'date_evaluation' => '2026-10-18',
                'statut' => Evaluation::STATUT_CONFIRMEE,
                'soumis_le' => now()->subDays(4),
                'confirme_le' => now()->subDays(3),
                'confirme_par' => $admin->id,
                'version' => 2,
            ],
        );

        $mathScores = ['CSP-2026-001' => 16.5, 'CSP-2026-002' => 14.0, 'CSP-2026-003' => 17.5, 'CSP-2026-004' => 11.5];
        $frScores = ['CSP-2026-001' => 15.0, 'CSP-2026-002' => 13.5, 'CSP-2026-003' => 16.0, 'CSP-2026-004' => 10.5];
        $pctScores = ['CSP-2026-001' => 15.5, 'CSP-2026-002' => 12.0, 'CSP-2026-003' => 16.5, 'CSP-2026-004' => 13.0];

        foreach ($inscriptions3e as $mat => $insc) {
            Note::query()->updateOrCreate(
                ['evaluation_id' => $evalMath1->id, 'inscription_id' => $insc->id],
                ['valeur' => $mathScores[$mat], 'est_absent' => false, 'commentaire' => 'Bon travail'],
            );
            Note::query()->updateOrCreate(
                ['evaluation_id' => $evalFr1->id, 'inscription_id' => $insc->id],
                ['valeur' => $frScores[$mat], 'est_absent' => false, 'commentaire' => 'Expression soignée'],
            );
            Note::query()->updateOrCreate(
                ['evaluation_id' => $evalPctSubmitted->id, 'inscription_id' => $insc->id],
                ['valeur' => $pctScores[$mat], 'est_absent' => false],
            );
        }

        Note::query()->updateOrCreate(
            ['evaluation_id' => $eval6eMath->id, 'inscription_id' => $inscKevin->id],
            ['valeur' => 15.25, 'est_absent' => false, 'commentaire' => 'Très encourageant'],
        );

        // 9. Absences & Annonces & Notifications
        AbsenceRetard::query()->updateOrCreate(
            ['eleve_id' => $inscriptions3e['CSP-2026-001']->eleve_id, 'date_evenement' => '2026-11-02'],
            [
                'classe_id' => $c3->id,
                'type' => AbsenceRetard::TYPE_RETARD,
                'motif' => 'Retard de 10 minutes (pluie)',
                'statut' => AbsenceRetard::STATUT_VALIDATED,
                'enregistre_par' => $teacher1->id,
                'valide_par' => $admin->id,
                'valide_le' => now()->subDays(2),
            ],
        );

        Annonce::query()->updateOrCreate(
            ['titre' => 'Remise des bulletins du 1er Trimestre'],
            [
                'resume' => 'Rencontre parents-professeurs le samedi 19 décembre de 08h30 à 12h30.',
                'contenu' => 'Chers parents, les bulletins provisoires du premier trimestre sont disponibles sur votre espace. Nous vous invitons à la rencontre pédagogique au collège.',
                'audience' => Annonce::AUDIENCE_ALL,
                'auteur_id' => $admin->id,
                'publie_le' => now()->subDays(2),
            ],
        );

        $notifService = app(NotificationUtilisateurService::class);
        $notifService->envoyer(
            $parent1,
            'grade_confirmed',
            'Nouvelle note publiée',
            'Les notes de Mathématiques et Français de Aïcha SOSSOU sont disponibles.',
            ['student_id' => $inscriptions3e['CSP-2026-001']->eleve_id],
            'demo:parent1:grades',
        );
        $notifService->envoyer(
            $admin,
            'assessment_submitted',
            'Lot de notes en attente de confirmation',
            'Interrogation écrite PCT (3ème A) soumise par Clarisse HOUNSOU.',
            ['assessment_id' => $evalPctSubmitted->id],
            'demo:admin:pct',
        );
    }
}
