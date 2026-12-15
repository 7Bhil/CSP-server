<?php

namespace Tests\Feature;

use App\Models\Niveau;
use App\Models\Utilisateur;
use Database\Seeders\RolesEtPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiBusinessEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Utilisateur $admin;

    private Utilisateur $teacher;

    private Utilisateur $parent;

    private Utilisateur $otherParent;

    private string $adminToken;

    private string $teacherToken;

    private string $parentToken;

    private string $otherParentToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesEtPermissionsSeeder::class);

        $this->admin = Utilisateur::factory()->create([
            'prenom' => 'Samuel',
            'nom' => 'KOUASSI',
            'identifiant_connexion' => 'admin@csp.bj',
        ]);
        $this->admin->assignRole('Administrateur');
        $this->adminToken = $this->admin->createToken('api')->plainTextToken;

        $this->teacher = Utilisateur::factory()->create([
            'prenom' => 'Clarisse',
            'nom' => 'HOUNSOU',
            'identifiant_connexion' => 'prof@csp.bj',
        ]);
        $this->teacher->assignRole('Enseignant');
        $this->teacherToken = $this->teacher->createToken('api')->plainTextToken;

        $this->parent = Utilisateur::factory()->create([
            'prenom' => 'Marthe',
            'nom' => 'SOSSOU',
            'identifiant_connexion' => '+22901000005',
            'telephone' => '+22901000005',
        ]);
        $this->parent->assignRole('Parent');
        $this->parentToken = $this->parent->createToken('api')->plainTextToken;

        $this->otherParent = Utilisateur::factory()->create([
            'prenom' => 'Autre',
            'nom' => 'TUTEUR',
            'identifiant_connexion' => '+22901000099',
        ]);
        $this->otherParent->assignRole('Parent');
        $this->otherParentToken = $this->otherParent->createToken('api')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_public_school_profile_and_admin_update_with_image_upload(): void
    {
        Storage::fake('public');

        $this->getJson('/api/v1/public/school')
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Complexe Scolaire Protestant');

        $this->asToken($this->parentToken)
            ->putJson('/api/v1/school', ['name' => 'Pirate'])
            ->assertStatus(403);

        $this->asToken($this->adminToken)
            ->putJson('/api/v1/school', [
                'name' => 'Collège Protestant de Cotonou',
                'slogan' => 'Rigueur et Excellence',
                'about' => ['Paragraphe 1'],
                'highlights' => [['title' => 'Discipline', 'text' => 'Suivi quotidien']],
                'key_figures' => [['label' => 'Classes', 'value' => '14']],
                'contact' => [
                    'address' => 'Cotonou, Bénin',
                    'phones' => ['+229 01 97 00 00 00'],
                    'email' => 'contact@csp.bj',
                    'opening_hours' => '08h00 - 17h00',
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Collège Protestant de Cotonou')
            ->assertJsonPath('data.contact.email', 'contact@csp.bj');

        $logo = UploadedFile::fake()->image('logo.png', 200, 200);
        $uploadResponse = $this->asToken($this->adminToken)
            ->post('/api/v1/school/images', [
                'type' => 'logo',
                'file' => $logo,
            ], ['Accept' => 'application/json']);

        $uploadResponse->assertStatus(200);
        $this->assertNotEmpty($uploadResponse->json('data.logo_url'));
    }

    public function test_full_academic_grading_review_parent_portal_and_notifications_flow(): void
    {
        $n6 = Niveau::query()->create(['code' => '6E', 'nom' => '6ème', 'ordre' => 1]);
        $n5 = Niveau::query()->create(['code' => '5E', 'nom' => '5ème', 'ordre' => 2]);
        $n6->update(['niveau_suivant_id' => $n5->id]);

        // 1. Levels & Academic year creation (auto-creates 3 trimesters) + activation
        $this->asToken($this->adminToken)->getJson('/api/v1/levels')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $yearRes = $this->asToken($this->adminToken)->postJson('/api/v1/academic-years', [
            'label' => '2026-2027',
            'starts_on' => '2026-09-14',
            'ends_on' => '2027-06-30',
        ])->assertStatus(201)->assertJsonCount(3, 'data.periods');

        $yearId = $yearRes->json('data.id');
        $period1Id = $yearRes->json('data.periods.0.id');

        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$yearId}/activate")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active');

        $this->asToken($this->adminToken)->patchJson("/api/v1/periods/{$period1Id}", [
            'status' => 'open',
        ])->assertStatus(200)->assertJsonPath('data.status', 'open');

        // 2. Subject, Classroom, Coefficient, Teaching assignment
        $mathId = $this->asToken($this->adminToken)->postJson('/api/v1/subjects', [
            'name' => 'Mathématiques',
            'code' => 'MATH',
        ])->assertStatus(201)->json('data.id');

        $classId = $this->asToken($this->adminToken)->postJson('/api/v1/classrooms', [
            'academic_year_id' => $yearId,
            'level_id' => $n6->id,
            'name' => '6ème A',
        ])->assertStatus(201)->json('data.id');

        $this->asToken($this->adminToken)->putJson("/api/v1/classrooms/{$classId}/subjects", [
            'subjects' => [['subject_id' => $mathId, 'coefficient' => 4]],
        ])->assertStatus(200)->assertJsonPath('data.subjects.0.coefficient', 4);

        $this->asToken($this->adminToken)->postJson('/api/v1/teaching-assignments', [
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $classId,
            'subject_id' => $mathId,
        ])->assertStatus(201);

        // 3. Student + Enrollment + Guardian link
        $studentRes = $this->asToken($this->adminToken)->postJson('/api/v1/students', [
            'first_name' => 'Aïcha',
            'last_name' => 'SOSSOU',
            'birth_date' => '2014-05-10',
            'sex' => 'F',
            'classroom_id' => $classId,
        ])->assertStatus(201);

        $studentId = $studentRes->json('data.id');
        $enrollmentId = $studentRes->json('data.current_enrollment.id');

        $this->asToken($this->adminToken)->putJson("/api/v1/students/{$studentId}/guardians", [
            'guardians' => [['user_id' => $this->parent->id, 'relationship' => 'mother']],
        ])->assertStatus(200)->assertJsonCount(1, 'data.guardians');

        // 4. Teacher overview + Assessment creation
        $this->asToken($this->teacherToken)->getJson('/api/v1/me/teaching')
            ->assertStatus(200)
            ->assertJsonPath('data.assignments.0.students_count', 1);

        $assessRes = $this->asToken($this->teacherToken)->postJson('/api/v1/assessments', [
            'classroom_id' => $classId,
            'subject_id' => $mathId,
            'period_id' => $period1Id,
            'type' => 'devoir',
            'title' => 'Devoir n°1',
            'date' => '2026-10-15',
        ])->assertStatus(201);

        $assessId = $assessRes->json('data.id');

        // Cannot submit incomplete assessment
        $this->asToken($this->teacherToken)->postJson("/api/v1/assessments/{$assessId}/submit", [
            'version' => 1,
        ])->assertStatus(422)->assertJsonPath('error.code', 'ASSESSMENT_INCOMPLETE');

        // Save grades (version 1 -> 2)
        $this->asToken($this->teacherToken)->putJson("/api/v1/assessments/{$assessId}/grades", [
            'version' => 1,
            'grades' => [
                ['enrollment_id' => $enrollmentId, 'value' => 16.5, 'is_absent' => false, 'comment' => 'Très bien'],
            ],
        ])->assertStatus(200)->assertJsonPath('data.version', 2);

        // Stale version conflict
        $this->asToken($this->teacherToken)->putJson("/api/v1/assessments/{$assessId}/grades", [
            'version' => 1,
            'grades' => [
                ['enrollment_id' => $enrollmentId, 'value' => 12, 'is_absent' => false],
            ],
        ])->assertStatus(409)->assertJsonPath('error.code', 'CONFLICT');

        // Submit assessment (notifies admin)
        $this->asToken($this->teacherToken)->postJson("/api/v1/assessments/{$assessId}/submit", [
            'version' => 2,
        ])->assertStatus(200)->assertJsonPath('data.status', 'submitted');

        // Admin dashboard sees 1 assessment to confirm
        $this->asToken($this->adminToken)->getJson('/api/v1/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.assessments_to_confirm', 1)
            ->assertJsonPath('data.students_active', 1)
            ->assertJsonPath('data.classrooms', 1);

        // Parent does NOT see unconfirmed grade yet
        $this->asToken($this->parentToken)->getJson("/api/v1/children/{$studentId}/grades?period_id={$period1Id}")
            ->assertStatus(200)
            ->assertJsonPath('data.overall_average', null)
            ->assertJsonCount(0, 'data.subjects.0.grades');

        // Other parent is forbidden
        $this->asToken($this->otherParentToken)->getJson("/api/v1/children/{$studentId}/grades")
            ->assertStatus(403);

        // Admin corrects submitted grade (version 2 -> 3) then confirms
        $this->asToken($this->adminToken)->putJson("/api/v1/assessments/{$assessId}/grades", [
            'version' => 2,
            'grades' => [
                ['enrollment_id' => $enrollmentId, 'value' => 17.0, 'is_absent' => false, 'comment' => 'Excellent'],
            ],
        ])->assertStatus(200)->assertJsonPath('data.version', 3);

        $this->asToken($this->adminToken)->postJson("/api/v1/assessments/{$assessId}/confirm", [
            'version' => 3,
        ])->assertStatus(200)->assertJsonPath('data.status', 'confirmed');

        // Parent now sees confirmed grade + unread_count = 1 + notification
        $this->asToken($this->parentToken)->getJson('/api/v1/me/children')
            ->assertStatus(200)
            ->assertJsonPath('data.0.unread_count', 1);

        $this->asToken($this->parentToken)->getJson("/api/v1/children/{$studentId}/grades?period_id={$period1Id}")
            ->assertStatus(200)
            ->assertJsonPath('data.overall_average', 17)
            ->assertJsonPath('data.subjects.0.grades.0.value', 17)
            ->assertJsonPath('data.subjects.0.grades.0.is_new', true);

        // Mark seen clears unread_count
        $this->asToken($this->parentToken)->postJson("/api/v1/children/{$studentId}/seen")
            ->assertStatus(204);

        $this->asToken($this->parentToken)->getJson('/api/v1/me/children')
            ->assertStatus(200)
            ->assertJsonPath('data.0.unread_count', 0);

        // Notifications endpoints
        $notifRes = $this->asToken($this->parentToken)->getJson('/api/v1/notifications')
            ->assertStatus(200)
            ->assertJsonPath('meta.unread_count', 1);

        $notifId = $notifRes->json('data.0.id');
        $this->asToken($this->parentToken)->postJson("/api/v1/notifications/{$notifId}/read")
            ->assertStatus(204);

        $this->asToken($this->parentToken)->getJson('/api/v1/notifications/unread-count')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 0);

        // Reopen confirmed assessment
        $this->asToken($this->adminToken)->postJson("/api/v1/assessments/{$assessId}/reopen", [
            'reason' => 'Correction demandée par le conseil',
        ])->assertStatus(200)->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 4);
    }

    public function test_users_management_csv_import_attendance_announcements_and_activity_logs(): void
    {
        // Users CRUD + suspend + reactivate + reset-password
        $createdUser = $this->asToken($this->adminToken)->postJson('/api/v1/users', [
            'first_name' => 'Jean',
            'last_name' => 'DOSSOU',
            'phone' => '01 97 11 22 33',
            'role' => 'teacher',
        ])->assertStatus(201);

        $newUserId = $createdUser->json('data.id');
        $this->assertNotEmpty($createdUser->json('data.temporary_password'));
        $this->assertSame('+2290197112233', $createdUser->json('data.login'));

        $this->asToken($this->adminToken)->postJson("/api/v1/users/{$newUserId}/suspend")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'suspended');

        $this->asToken($this->adminToken)->postJson("/api/v1/users/{$newUserId}/reactivate")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active');

        $this->asToken($this->adminToken)->postJson("/api/v1/users/{$newUserId}/reset-password")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['temporary_password']]);

        // Setup year + class for CSV import & attendance
        $n6 = Niveau::query()->create(['code' => '6E', 'nom' => '6ème', 'ordre' => 1]);
        $yearId = $this->asToken($this->adminToken)->postJson('/api/v1/academic-years', [
            'label' => '2026-2027',
            'starts_on' => '2026-09-14',
            'ends_on' => '2027-06-30',
        ])->json('data.id');
        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$yearId}/activate");
        $classId = $this->asToken($this->adminToken)->postJson('/api/v1/classrooms', [
            'academic_year_id' => $yearId,
            'level_id' => $n6->id,
            'name' => '6ème A',
        ])->json('data.id');

        // CSV import dry run then real import
        $csv = "first_name,last_name,birth_date,sex,matricule,classroom\nKévin,ADJA,2015-03-20,M,CSP-2026-001,6ème A\n";
        $dryFile = UploadedFile::fake()->createWithContent('students.csv', $csv);

        $this->asToken($this->adminToken)->post('/api/v1/imports/students', [
            'file' => $dryFile,
            'dry_run' => 'true',
        ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.created', 1);

        $this->assertDatabaseCount('eleves', 0);

        $realFile = UploadedFile::fake()->createWithContent('students.csv', $csv);
        $this->asToken($this->adminToken)->post('/api/v1/imports/students', [
            'file' => $realFile,
            'dry_run' => 'false',
        ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.created', 1);

        $studentId = $this->asToken($this->adminToken)->getJson('/api/v1/students?q=ADJA')
            ->assertStatus(200)
            ->json('data.0.id');

        $this->asToken($this->adminToken)->putJson("/api/v1/students/{$studentId}/guardians", [
            'guardians' => [['user_id' => $this->parent->id, 'relationship' => 'mother']],
        ])->assertStatus(200);

        // Attendance: teacher records -> hidden from parent until admin validates
        $attId = $this->asToken($this->teacherToken)->postJson('/api/v1/attendance', [
            'student_id' => $studentId,
            'classroom_id' => $classId,
            'date' => '2026-10-16',
            'type' => 'absence',
            'reason' => 'Absent au cours du matin',
        ])->assertStatus(201)->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->asToken($this->parentToken)->getJson('/api/v1/attendance')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->asToken($this->adminToken)->postJson("/api/v1/attendance/{$attId}/validate")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'validated');

        $this->asToken($this->parentToken)->getJson('/api/v1/attendance')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Announcements audience scoping
        $this->asToken($this->adminToken)->postJson('/api/v1/announcements', [
            'title' => 'Réunion parents',
            'summary' => 'Samedi 9h',
            'body' => 'Ordre du jour : bilan du trimestre 1.',
            'audience' => 'parents',
        ])->assertStatus(201);

        $this->asToken($this->parentToken)->getJson('/api/v1/announcements')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->asToken($this->teacherToken)->getJson('/api/v1/announcements')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Activity logs
        $this->asToken($this->adminToken)->getJson('/api/v1/activity-logs')
            ->assertStatus(200);
        $this->asToken($this->parentToken)->getJson('/api/v1/activity-logs')
            ->assertStatus(403);
    }

    public function test_year_structure_cloning_promotion_and_enrollment_lifecycle(): void
    {
        $n6 = Niveau::query()->create(['code' => '6E', 'nom' => '6ème', 'ordre' => 1]);
        $n5 = Niveau::query()->create(['code' => '5E', 'nom' => '5ème', 'ordre' => 2]);
        $n6->update(['niveau_suivant_id' => $n5->id]);

        $year1Id = $this->asToken($this->adminToken)->postJson('/api/v1/academic-years', [
            'label' => '2026-2027',
            'starts_on' => '2026-09-14',
            'ends_on' => '2027-06-30',
        ])->assertStatus(201)->json('data.id');

        $year2Id = $this->asToken($this->adminToken)->postJson('/api/v1/academic-years', [
            'label' => '2027-2028',
            'starts_on' => '2027-09-13',
            'ends_on' => '2028-06-30',
        ])->assertStatus(201)->json('data.id');

        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$year1Id}/activate")->assertStatus(200);

        $mathId = $this->asToken($this->adminToken)->postJson('/api/v1/subjects', [
            'name' => 'Mathématiques',
            'code' => 'MATH',
        ])->json('data.id');

        $c6Id = $this->asToken($this->adminToken)->postJson('/api/v1/classrooms', [
            'academic_year_id' => $year1Id,
            'level_id' => $n6->id,
            'name' => '6ème A',
        ])->json('data.id');

        $this->asToken($this->adminToken)->putJson("/api/v1/classrooms/{$c6Id}/subjects", [
            'subjects' => [['subject_id' => $mathId, 'coefficient' => 3]],
        ])->assertStatus(200);

        $this->asToken($this->adminToken)->postJson('/api/v1/teaching-assignments', [
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $c6Id,
            'subject_id' => $mathId,
        ])->assertStatus(201);

        // Clone structure into year 2 (including teaching assignments)
        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$year2Id}/clone-structure", [
            'source_academic_year_id' => $year1Id,
            'copy_teaching_assignments' => true,
        ])->assertStatus(200);

        $this->asToken($this->adminToken)->getJson("/api/v1/classrooms?academic_year_id={$year2Id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Create 5ème A in year 2 for promotion target
        $c5Year2Id = $this->asToken($this->adminToken)->postJson('/api/v1/classrooms', [
            'academic_year_id' => $year2Id,
            'level_id' => $n5->id,
            'name' => '5ème A',
        ])->assertStatus(201)->json('data.id');

        // Enroll student, deactivate -> reactivate, then promote to year 2
        $studentRes = $this->asToken($this->adminToken)->postJson('/api/v1/students', [
            'first_name' => 'Luc',
            'last_name' => 'KPOSSA',
            'birth_date' => '2014-01-12',
            'sex' => 'M',
            'classroom_id' => $c6Id,
        ])->assertStatus(201);

        $enrollmentId = $studentRes->json('data.current_enrollment.id');

        $this->asToken($this->adminToken)->postJson("/api/v1/enrollments/{$enrollmentId}/deactivate", [
            'reason' => 'absent_at_start',
        ])->assertStatus(200)->assertJsonPath('data.status', 'inactive');

        $this->asToken($this->adminToken)->postJson("/api/v1/enrollments/{$enrollmentId}/reactivate")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active');

        $this->asToken($this->adminToken)->getJson("/api/v1/academic-years/{$year1Id}/promotion/preview")
            ->assertStatus(200)
            ->assertJsonPath('data.summary.promoted', 1)
            ->assertJsonPath('data.items.0.proposed_level.code', '5E');

        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$year1Id}/promotion/apply", [
            'to_academic_year_id' => $year2Id,
            'decisions' => [
                [
                    'enrollment_id' => $enrollmentId,
                    'outcome' => 'promoted',
                    'target_classroom_id' => $c5Year2Id,
                ],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('data.created_enrollments', 1)
            ->assertJsonPath('data.summary.promoted', 1);
    }

    public function test_bulletin_class_stats_rank_ties_and_admin_classroom_bulletins_endpoint(): void
    {
        $n3 = Niveau::query()->create(['code' => '3E', 'nom' => '3ème', 'ordre' => 4]);
        $yearRes = $this->asToken($this->adminToken)->postJson('/api/v1/academic-years', [
            'label' => '2026-2027',
            'starts_on' => '2026-09-14',
            'ends_on' => '2027-06-30',
        ]);
        $yearId = $yearRes->json('data.id');
        $periodId = $yearRes->json('data.periods.0.id');
        $this->asToken($this->adminToken)->postJson("/api/v1/academic-years/{$yearId}/activate");
        $this->asToken($this->adminToken)->patchJson("/api/v1/periods/{$periodId}", ['status' => 'open']);

        $mathId = $this->asToken($this->adminToken)->postJson('/api/v1/subjects', ['name' => 'Mathématiques', 'code' => 'MATH'])->json('data.id');
        $classId = $this->asToken($this->adminToken)->postJson('/api/v1/classrooms', [
            'academic_year_id' => $yearId,
            'level_id' => $n3->id,
            'name' => '3ème A',
        ])->json('data.id');
        $this->asToken($this->adminToken)->putJson("/api/v1/classrooms/{$classId}/subjects", [
            'subjects' => [['subject_id' => $mathId, 'coefficient' => 4]],
        ]);
        $this->asToken($this->adminToken)->postJson('/api/v1/teaching-assignments', [
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $classId,
            'subject_id' => $mathId,
        ]);

        // 3 students: 18 (rank 1), 14 (rank 2), 14 (rank 2)
        $s1 = $this->asToken($this->adminToken)->postJson('/api/v1/students', [
            'first_name' => 'Alice', 'last_name' => 'A', 'birth_date' => '2012-01-01', 'sex' => 'F', 'classroom_id' => $classId,
        ])->json('data');
        $s2 = $this->asToken($this->adminToken)->postJson('/api/v1/students', [
            'first_name' => 'Bob', 'last_name' => 'B', 'birth_date' => '2012-02-02', 'sex' => 'M', 'classroom_id' => $classId,
        ])->json('data');
        $s3 = $this->asToken($this->adminToken)->postJson('/api/v1/students', [
            'first_name' => 'Carole', 'last_name' => 'C', 'birth_date' => '2012-03-03', 'sex' => 'F', 'classroom_id' => $classId,
        ])->json('data');

        $this->asToken($this->adminToken)->putJson("/api/v1/students/{$s2['id']}/guardians", [
            'guardians' => [['user_id' => $this->parent->id, 'relationship' => 'mother']],
        ]);

        $evalId = $this->asToken($this->teacherToken)->postJson('/api/v1/assessments', [
            'classroom_id' => $classId, 'subject_id' => $mathId, 'period_id' => $periodId,
            'type' => 'devoir', 'title' => 'DS 1', 'date' => '2026-10-10',
        ])->json('data.id');

        $this->asToken($this->teacherToken)->putJson("/api/v1/assessments/{$evalId}/grades", [
            'version' => 1,
            'grades' => [
                ['enrollment_id' => $s1['current_enrollment']['id'], 'value' => 18, 'is_absent' => false],
                ['enrollment_id' => $s2['current_enrollment']['id'], 'value' => 14, 'is_absent' => false],
                ['enrollment_id' => $s3['current_enrollment']['id'], 'value' => 14, 'is_absent' => false],
            ],
        ]);
        $this->asToken($this->teacherToken)->postJson("/api/v1/assessments/{$evalId}/submit", ['version' => 2]);
        $this->asToken($this->adminToken)->postJson("/api/v1/assessments/{$evalId}/confirm", ['version' => 2]);

        // Parent sees rank 2/3 and exact class min/max/avg
        $this->asToken($this->parentToken)->getJson("/api/v1/children/{$s2['id']}/grades?period_id={$periodId}")
            ->assertStatus(200)
            ->assertJsonPath('data.class_stats.rank', 2)
            ->assertJsonPath('data.class_stats.total_students', 3)
            ->assertJsonPath('data.class_stats.highest_average', 18)
            ->assertJsonPath('data.class_stats.lowest_average', 14)
            ->assertJsonPath('data.class_stats.class_average', 15.33);

        // Parent cannot access admin batch bulletins endpoint
        $this->asToken($this->parentToken)->getJson("/api/v1/classrooms/{$classId}/bulletins?period_id={$periodId}")
            ->assertStatus(403);

        // Admin gets all 3 bulletins for the classroom in one call
        $this->asToken($this->adminToken)->getJson("/api/v1/classrooms/{$classId}/bulletins?period_id={$periodId}")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.class_stats.rank', 1)
            ->assertJsonPath('data.1.class_stats.rank', 2)
            ->assertJsonPath('data.2.class_stats.rank', 2);
    }
}
