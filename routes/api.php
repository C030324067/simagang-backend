<?php

use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\DivisionController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\ExecutiveReportController;
use App\Http\Controllers\Api\InternshipPeriodController;
use App\Http\Controllers\Api\LogbookController;
use App\Http\Controllers\Api\PenilaianSmkController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UserApprovalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RegisterApplicationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:5,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1');
});

Route::get('/divisions', [DivisionController::class, 'index']);
Route::get('/internship-periods/current-status', [InternshipPeriodController::class, 'currentStatus']);
Route::get('/public/verify-cert/{hash}', [CertificateController::class, 'verify']);
Route::post('/applications/register', [RegisterApplicationController::class, 'store'])
    ->middleware('throttle:5,1');
Route::get('/applications/track/{trackingCode}', [ApplicationController::class, 'track'])
    ->middleware('throttle:30,1');
Route::get('/applications/track/{trackingCode}/letter', [ApplicationController::class, 'downloadTrackingLetter'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('applications.tracking-letter');

/*
|--------------------------------------------------------------------------
| Protected Routes (Sanctum Authenticated)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'account.expiration'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::prefix('kadis')->middleware('role:kadis')->group(function () {
        Route::get('/executive-report', [ExecutiveReportController::class, 'index']);
        Route::get('/executive-report/export-pdf', [ExecutiveReportController::class, 'exportPdf']);
    });

    Route::middleware('role:admin_kepegawaian')->group(function () {
        Route::get('/internship-periods', [InternshipPeriodController::class, 'index']);
        Route::put('/internship-periods', [InternshipPeriodController::class, 'upsert']);
        Route::delete('/internship-periods/{internshipPeriod}', [InternshipPeriodController::class, 'destroy'])
            ->whereNumber('internshipPeriod');
    });

    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:5,1');

    Route::get('/announcements', [AnnouncementController::class, 'index'])
        ->middleware('role:kabid,mentor,intern,admin,admin_kepegawaian');
    Route::post('/announcements', [AnnouncementController::class, 'store'])
        ->middleware('role:kabid,admin,admin_kepegawaian');
    Route::match(['put', 'patch'], '/announcements/{announcement}', [AnnouncementController::class, 'update'])
        ->middleware('role:kabid,admin,admin_kepegawaian');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
        ->middleware('role:kabid,admin,admin_kepegawaian');

    Route::post('/users/{user}/approve', [UserApprovalController::class, 'approve'])
        ->middleware('role:admin_kepegawaian,kadis');
    Route::get('/kabid/interns', [ApplicationController::class, 'kabidInterns'])
        ->middleware('role:kabid');

    // Auth profile & logout
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/profile', [AuthController::class, 'updateProfile']);
    });

    // Application Workflow Endpoints
    Route::prefix('applications')->group(function () {
        Route::get('/my-application', [ApplicationController::class, 'myApplication'])->middleware('role:intern');
        Route::get('/kepegawaian', [ApplicationController::class, 'kepegawaian'])->middleware('role:admin_kepegawaian');
        Route::get('/{application}/documents/{document}', [ApplicationController::class, 'document'])
            ->middleware('role:admin_kepegawaian,kabid');
        Route::get('/kabid', [ApplicationController::class, 'kabid'])->middleware('role:kabid');
        Route::get('/{application}/mentors', [ApplicationController::class, 'mentors'])->middleware('role:kabid');
        Route::get('/kadis', [ApplicationController::class, 'kadis'])->middleware('role:kadis');
        Route::get('/active', [ApplicationController::class, 'kadisActiveInterns'])->middleware('role:kadis');
        Route::put('/{application}/status', [ApplicationController::class, 'updateStatus'])
            ->middleware('role:admin_kepegawaian,kadis');
        Route::post('/{id}/surat-balasan', [ApplicationController::class, 'generateSuratBalasan'])
            ->whereNumber('id')
            ->middleware('role:admin_kepegawaian');
        Route::post('/{application}/upload-letter', [ApplicationController::class, 'uploadOfficialLetter'])
            ->middleware('role:admin_kepegawaian');
        Route::put('/{application}/issue-letter', [ApplicationController::class, 'issueLetter'])
            ->middleware('role:admin_kepegawaian');
        Route::get('/{application}/official-letter', [ApplicationController::class, 'downloadOfficialLetter'])
            ->middleware('role:intern');

        // Legacy workflow paths remain available for existing clients.
        Route::middleware('role:intern')->group(function () {
            Route::post('/submit', [ApplicationController::class, 'submit']);
        });

        Route::middleware('role:admin_kepegawaian')->group(function () {
            Route::get('/pending-kepegawaian', [ApplicationController::class, 'pendingKepegawaian']);
            Route::put('/{application}/approve-kepegawaian', [ApplicationController::class, 'approveKepegawaian']);
            Route::get('/pending-letters', [ApplicationController::class, 'pendingLetters']);
            Route::post('/{application}/official-letter', [ApplicationController::class, 'uploadOfficialLetter']);
        });

        Route::middleware('role:kabid')->group(function () {
            Route::get('/pending-kabid', [ApplicationController::class, 'pendingKabid']);
            Route::put('/{application}/approve-kabid', [ApplicationController::class, 'approveKabid']);
        });

        Route::middleware('role:kadis')->group(function () {
            Route::get('/pending-kadis', [ApplicationController::class, 'pendingKadis']);
            Route::get('/history-kadis', [ApplicationController::class, 'kadisHistory']);
            Route::put('/{application}/approve-kadis', [ApplicationController::class, 'approveKadis']);
        });

        Route::middleware('role:admin_kepegawaian,kabid,kadis,mentor')->group(function () {
            Route::get('/', [ApplicationController::class, 'index']);
        });

        Route::get('/{application}', [ApplicationController::class, 'show']);
    });

    // Attendance Endpoints
    Route::prefix('attendances')->group(function () {
        Route::get('/', [AttendanceController::class, 'index']);

        Route::middleware('role:intern,mentor')->get('/summary', [AttendanceController::class, 'summary']);

        Route::middleware('role:intern')->group(function () {
            Route::get('/today', [AttendanceController::class, 'today']);
            Route::post('/check-in', [AttendanceController::class, 'checkIn']);
            Route::post('/check-out', [AttendanceController::class, 'checkOut']);
        });

        Route::middleware('role:mentor')->group(function () {
            Route::get('/pending-approval', [AttendanceController::class, 'pendingApprovals']);
            Route::get('/{attendance}/files/{kind}', [AttendanceController::class, 'file']);
            Route::put('/{attendance}/review', [AttendanceController::class, 'review']);
        });
    });

    // Logbook Endpoints
    Route::prefix('logbooks')->group(function () {
        Route::get('/', [LogbookController::class, 'index']);

        Route::middleware('role:intern')->group(function () {
            Route::post('/', [LogbookController::class, 'store']);
        });
        Route::middleware('role:mentor,admin_kepegawaian')->put('/{logbook}/verify', [LogbookController::class, 'verify']);
    });

    // Task Management Endpoints
    Route::prefix('tasks')->group(function () {
        Route::get('/', [TaskController::class, 'index']);
        Route::middleware('role:intern,mentor,kabid')->get('/{task}/submission', [TaskController::class, 'downloadSubmission']);

        Route::middleware('role:mentor')->group(function () {
            Route::post('/', [TaskController::class, 'store']);
        });

        Route::middleware('role:intern,mentor,kabid')->group(function () {
            Route::get('/{task}/attachment', [TaskController::class, 'downloadAttachment']);
            Route::get('/{task}/revision-file', [TaskController::class, 'downloadRevisionFile']);
        });

        Route::middleware('role:intern,mentor')->group(function () {
            Route::post('/{task}/status', [TaskController::class, 'updateStatus']);
            Route::put('/{task}/status', [TaskController::class, 'updateStatus']);
        });
    });

    // Evaluation Endpoints
    Route::prefix('evaluations')->group(function () {
        Route::get('/', [EvaluationController::class, 'index']);
        Route::middleware('role:mentor,intern')->get('/metrics/{intern}', [EvaluationController::class, 'metrics']);
        Route::middleware('role:mentor')->get('/rubric/{application}', [EvaluationController::class, 'rubric']);
        Route::get('/{intern}', [EvaluationController::class, 'show'])->middleware('role:mentor,intern');

        Route::middleware('role:mentor')->group(function () {
            Route::post('/', [EvaluationController::class, 'store']);
            Route::post('/{evaluation}/generate-certificate', [CertificateController::class, 'generateFromEvaluation']);
        });
    });

    Route::prefix('penilaian-smk')->middleware('role:mentor,admin_kepegawaian')->group(function () {
        Route::get('/aspects', [PenilaianSmkController::class, 'aspects']);
        Route::post('/aspects', [PenilaianSmkController::class, 'storeAspect']);
        Route::put('/aspects/{aspect}', [PenilaianSmkController::class, 'updateAspect']);
        Route::delete('/aspects/{aspect}', [PenilaianSmkController::class, 'destroyAspect']);
        Route::get('/{application}', [PenilaianSmkController::class, 'scores']);
        Route::put('/{application}', [PenilaianSmkController::class, 'saveScores']);
    });

    // Certificate Endpoints
    Route::prefix('certificates')->group(function () {
        Route::middleware('role:intern,mentor,admin_kepegawaian')->group(function () {
            Route::get('/{id}/download', [CertificateController::class, 'downloadPdf']);
        });

        Route::middleware('role:intern')->group(function () {
            Route::get('/my-certificate', [CertificateController::class, 'myCertificate']);
        });

        Route::middleware('role:admin_kepegawaian')->group(function () {
            Route::post('/generate', [CertificateController::class, 'generate']);
            Route::get('/{application}/preview', [CertificateController::class, 'preview']);
            Route::post('/{application}/issue', [CertificateController::class, 'issueApplication']);
        });
    });
});
