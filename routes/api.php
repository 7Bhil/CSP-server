<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AdminDashboardController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AssessmentController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\LevelController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ParentPortalController;
use App\Http\Controllers\Api\V1\PeriodController;
use App\Http\Controllers\Api\V1\SchoolController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentImportController;
use App\Http\Controllers\Api\V1\SubjectController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\TeachingAssignmentController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public
    Route::get('/public/school', [SchoolController::class, 'showPublic'])->name('public.school');

    // Auth
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    Route::middleware(['auth:sanctum', 'account.active', 'force.password.change'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:change-password')->name('auth.change-password');

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

        // Parent portal
        Route::get('/me/children', [ParentPortalController::class, 'myChildren']);
        Route::get('/children/{studentId}/grades', [ParentPortalController::class, 'childGrades'])->whereNumber('studentId');
        Route::post('/children/{studentId}/seen', [ParentPortalController::class, 'markSeen'])->whereNumber('studentId');

        // Teacher portal
        Route::get('/me/teaching', [TeacherController::class, 'overview']);

        // Assessments & grades
        Route::get('/assessments', [AssessmentController::class, 'index']);
        Route::post('/assessments', [AssessmentController::class, 'store']);
        Route::get('/assessments/{id}', [AssessmentController::class, 'show'])->whereNumber('id');
        Route::patch('/assessments/{id}', [AssessmentController::class, 'update'])->whereNumber('id');
        Route::delete('/assessments/{id}', [AssessmentController::class, 'destroy'])->whereNumber('id');
        Route::put('/assessments/{id}/grades', [AssessmentController::class, 'saveGrades'])->whereNumber('id');
        Route::post('/assessments/{id}/submit', [AssessmentController::class, 'submit'])->whereNumber('id');
        Route::post('/assessments/{id}/confirm', [AssessmentController::class, 'confirm'])->whereNumber('id');
        Route::post('/assessments/{id}/reopen', [AssessmentController::class, 'reopen'])->whereNumber('id');

        // Admin dashboard & school settings
        Route::get('/admin/dashboard', [AdminDashboardController::class, 'show']);
        Route::put('/school', [SchoolController::class, 'update']);
        Route::post('/school/images', [SchoolController::class, 'uploadImage']);

        // Academic structure
        Route::get('/levels', [LevelController::class, 'index']);
        Route::get('/academic-years', [AcademicYearController::class, 'index']);
        Route::post('/academic-years', [AcademicYearController::class, 'store']);
        Route::post('/academic-years/{id}/activate', [AcademicYearController::class, 'activate'])->whereNumber('id');
        Route::post('/academic-years/{id}/clone-structure', [AcademicYearController::class, 'cloneStructure'])->whereNumber('id');
        Route::get('/academic-years/{id}/promotion/preview', [AcademicYearController::class, 'promotionPreview'])->whereNumber('id');
        Route::post('/academic-years/{id}/promotion/apply', [AcademicYearController::class, 'promotionApply'])->whereNumber('id');
        Route::patch('/periods/{id}', [PeriodController::class, 'update'])->whereNumber('id');

        // Classrooms, subjects & teaching assignments
        Route::get('/classrooms', [ClassroomController::class, 'index']);
        Route::post('/classrooms', [ClassroomController::class, 'store']);
        Route::put('/classrooms/{id}/subjects', [ClassroomController::class, 'setSubjects'])->whereNumber('id');
        Route::get('/classrooms/{id}/bulletins', [ClassroomController::class, 'bulletins'])->whereNumber('id');
        Route::get('/subjects', [SubjectController::class, 'index']);
        Route::post('/subjects', [SubjectController::class, 'store']);
        Route::get('/teaching-assignments', [TeachingAssignmentController::class, 'index']);
        Route::post('/teaching-assignments', [TeachingAssignmentController::class, 'store']);
        Route::delete('/teaching-assignments/{id}', [TeachingAssignmentController::class, 'destroy'])->whereNumber('id');

        // Users
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::post('/users/{id}/reset-password', [UserController::class, 'resetPassword'])->whereNumber('id');
        Route::post('/users/{id}/suspend', [UserController::class, 'suspend'])->whereNumber('id');
        Route::post('/users/{id}/reactivate', [UserController::class, 'reactivate'])->whereNumber('id');

        // Students, guardians, enrollments & CSV import
        Route::get('/students', [StudentController::class, 'index']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::get('/students/{id}', [StudentController::class, 'show'])->whereNumber('id');
        Route::put('/students/{id}/guardians', [StudentController::class, 'setGuardians'])->whereNumber('id');
        Route::post('/enrollments', [EnrollmentController::class, 'store']);
        Route::patch('/enrollments/{id}', [EnrollmentController::class, 'update'])->whereNumber('id');
        Route::post('/enrollments/{id}/deactivate', [EnrollmentController::class, 'deactivate'])->whereNumber('id');
        Route::post('/enrollments/{id}/reactivate', [EnrollmentController::class, 'reactivate'])->whereNumber('id');
        Route::post('/imports/students', [StudentImportController::class, 'import']);

        // P2/P3 modules: attendance, announcements, activity logs
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::post('/attendance', [AttendanceController::class, 'store']);
        Route::post('/attendance/{id}/validate', [AttendanceController::class, 'validateRecord'])->whereNumber('id');
        Route::get('/announcements', [AnnouncementController::class, 'index']);
        Route::post('/announcements', [AnnouncementController::class, 'store']);
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    });
});
