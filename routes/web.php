<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminRbacController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\HierarchyController;
use App\Http\Controllers\Assignment\AgentAssignmentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Discrepancy\DiscrepancyReportController;
use App\Http\Controllers\ElectionController;
use App\Http\Controllers\ElectionResultsController;
use App\Http\Controllers\Evidence\EvidenceUploadController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LgaController;
use App\Http\Controllers\PollingUnitController;
use App\Http\Controllers\SituationRoomController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\Submission\SubmitController;
use App\Http\Controllers\SubmissionReviewController;
use App\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

Route::get('up', HealthController::class)->name('health');

Route::get('/', HomeController::class)->name('home');

Route::get('elections', [ElectionController::class, 'index'])->name('elections.index');
Route::get('elections/{election}', [ElectionController::class, 'show'])->name('elections.show');
Route::get('elections/{election}/states/{state}', [ElectionResultsController::class, 'state'])->name('elections.results.state');
Route::get('elections/{election}/lgas/{lga}', [ElectionResultsController::class, 'lga'])->name('elections.results.lga');
Route::get('elections/{election}/wards/{ward}', [ElectionResultsController::class, 'ward'])->name('elections.results.ward');
Route::get('elections/{election}/polling-units/{polling_unit}', [ElectionResultsController::class, 'pollingUnit'])->name('elections.results.polling-unit');

Route::get('states/{state}', [StateController::class, 'show'])->name('states.show');
Route::get('lgas/{lga}', [LgaController::class, 'show'])->name('lgas.show');
Route::get('wards/{ward}', [WardController::class, 'show'])->name('wards.show');
Route::get('polling-units/{polling_unit}', [PollingUnitController::class, 'show'])->name('polling-units.show');

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('submission/create', [SubmitController::class, 'create'])->name('submission.create');
    Route::post('submission', [SubmitController::class, 'store'])->middleware('throttle:submissions')->name('submission.store');
    Route::get('submission', [SubmitController::class, 'index'])->name('submission.index');
    Route::get('submission/{submission}', [SubmitController::class, 'show'])->name('submission.show');
    Route::put('submission/{submission}', [SubmitController::class, 'update'])->name('submission.update');
    Route::delete('submission/{submission}', [SubmitController::class, 'destroy'])->name('submission.destroy');

    Route::get('evidence/upload', [EvidenceUploadController::class, 'create'])->name('evidence.upload');
    Route::post('evidence', [EvidenceUploadController::class, 'store'])->middleware('throttle:uploads')->name('evidence.store');
    Route::get('evidence/{evidence_file}', [EvidenceUploadController::class, 'show'])->name('evidence.show');
    Route::delete('evidence/{evidence_file}', [EvidenceUploadController::class, 'destroy'])->name('evidence.destroy');

    Route::get('discrepancies', [DiscrepancyReportController::class, 'index'])->name('discrepancies.index');
    Route::get('discrepancies/create', [DiscrepancyReportController::class, 'create'])->name('discrepancies.create');
    Route::post('discrepancies', [DiscrepancyReportController::class, 'store'])->name('discrepancies.store');
    Route::get('discrepancies/{report}', [DiscrepancyReportController::class, 'show'])->name('discrepancies.show');
    Route::put('discrepancies/{report}', [DiscrepancyReportController::class, 'update'])->name('discrepancies.update');
    Route::delete('discrepancies/{report}', [DiscrepancyReportController::class, 'destroy'])->name('discrepancies.destroy');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('situation-room', [SituationRoomController::class, 'index'])
        ->middleware('situation-room.access')
        ->name('situation-room');

    Route::post('situation-room/submissions/{submission}/review', [SubmissionReviewController::class, 'store'])
        ->middleware('situation-room.access')
        ->name('situation-room.submissions.review');

    // ========================================================================
    // Admin API — RBAC console (role: super_admin or permission gate)
    // ========================================================================
    Route::prefix('api/admin')->name('api.admin.')->middleware('permission:roles.permissions.manage')->group(function (): void {
        Route::get('rbac/roles', [AdminRbacController::class, 'roles'])->name('rbac.roles');
        Route::get('rbac/permissions', [AdminRbacController::class, 'permissions'])->name('rbac.permissions');
        Route::get('rbac/permission-catalog', [AdminRbacController::class, 'permissionCatalog'])->name('rbac.permission-catalog');
        Route::get('rbac/matrix', [AdminRbacController::class, 'matrix'])->name('rbac.matrix');
        Route::post('rbac/grant', [AdminRbacController::class, 'grant'])->name('rbac.grant');
        Route::post('rbac/revoke', [AdminRbacController::class, 'revoke'])->name('rbac.revoke');
        Route::post('rbac/bulk', [AdminRbacController::class, 'bulkUpdate'])->name('rbac.bulk');
        Route::post('rbac/roles', [AdminRbacController::class, 'createRole'])->name('rbac.roles.store');
        Route::post('rbac/roles/{role}/reset', [AdminRbacController::class, 'resetRole'])->name('rbac.roles.reset');
        Route::delete('rbac/roles/{role}', [AdminRbacController::class, 'deleteRole'])->name('rbac.roles.destroy');
        Route::get('users', [AdminRbacController::class, 'users'])->name('rbac.users');
        Route::get('users/{user}/permissions', [AdminRbacController::class, 'userPermissions'])->name('users.permissions');
        Route::post('users/{user}/permissions', [AdminRbacController::class, 'updateUserPermissions'])->name('users.permissions.update');
        Route::post('users/{user}/permissions/grant', [AdminRbacController::class, 'grantUserPermission'])->name('users.permissions.grant');
        Route::post('users/{user}/permissions/grant-many', [AdminRbacController::class, 'grantUserPermissions'])->name('users.permissions.grant-many');
        Route::post('users/{user}/permissions/revoke', [AdminRbacController::class, 'revokeUserPermission'])->name('users.permissions.revoke');
        Route::post('users/{user}/permissions/revoke-many', [AdminRbacController::class, 'revokeUserPermissions'])->name('users.permissions.revoke-many');
        Route::post('users/{user}/permissions/clear', [AdminRbacController::class, 'clearUserPermission'])->name('users.permissions.clear');
        Route::post('users/{user}/permissions/clear-many', [AdminRbacController::class, 'clearUserPermissions'])->name('users.permissions.clear-many');
        Route::post('users/{user}/assign-role', [AdminRbacController::class, 'assignRole'])->name('users.assign-role');
        Route::post('users/{user}/revoke-role', [AdminRbacController::class, 'revokeRole'])->name('users.revoke-role');
        Route::post('users/{user}/toggle-access', [AdminRbacController::class, 'toggleAccess'])->name('users.toggle-access');

        // Permission scopes (row-level scoping).
        Route::get('rbac/scopes', [AdminRbacController::class, 'scopes'])->name('rbac.scopes');
        Route::post('rbac/scopes', [AdminRbacController::class, 'storeScope'])->name('rbac.scopes.store');
        Route::delete('rbac/scopes/{scope}', [AdminRbacController::class, 'destroyScope'])->name('rbac.scopes.destroy');
    });

    // ========================================================================
    // Admin web console — role-gated sections
    // ========================================================================
    Route::prefix('admin')->name('admin.')->group(function (): void {
        // Dashboard — any admin-console role.
        Route::get('dashboard', [AdminController::class, 'dashboard'])
            ->middleware('role:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent,viewer')
            ->name('dashboard');

        // Hierarchy (any signed-in officer).
        Route::get('hierarchy', fn () => \Inertia\Inertia::render('admin/hierarchy'))->name('hierarchy');
        Route::get('hierarchy/chain', [HierarchyController::class, 'chain'])->name('hierarchy.chain');
        Route::get('hierarchy/tree', [HierarchyController::class, 'tree'])->name('hierarchy.tree');
        Route::get('hierarchy/oversight', [HierarchyController::class, 'oversight'])->name('hierarchy.oversight');

        // Users — super_admin + admin.
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::get('users', [AdminController::class, 'users'])->name('users');
            Route::post('users', [AdminController::class, 'storeUser'])->name('users.store');
            Route::put('users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
            Route::delete('users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');

            // Enrollment console — full agent/officer onboarding.
            Route::get('enrollment', [EnrollmentController::class, 'index'])->name('enrollment');
            Route::post('enrollment', [EnrollmentController::class, 'store'])->name('enrollment.store');
            Route::put('enrollment/{user}', [EnrollmentController::class, 'update'])->name('enrollment.update');
            Route::post('enrollment/{user}/credentials', [EnrollmentController::class, 'reissueCredentials'])->name('enrollment.credentials');
            Route::post('enrollment/{user}/status', [EnrollmentController::class, 'toggleStatus'])->name('enrollment.status');
            Route::delete('enrollment/{user}', [EnrollmentController::class, 'destroy'])->name('enrollment.destroy');
            Route::get('geography', [EnrollmentController::class, 'geographyData'])->name('geography');
        });

        // RBAC — permission-gated so temporary grants and custom roles work.
        Route::middleware('permission:roles.permissions.manage')->group(function (): void {
            Route::get('rbac', [AdminController::class, 'rbac'])->name('rbac');
        });

        // Parties.
        Route::middleware('role:super_admin,admin,party_admin,analyst_admin')->group(function (): void {
            Route::get('parties', [AdminController::class, 'parties'])->name('parties');
            Route::post('parties', [AdminController::class, 'storeParty'])->middleware('permission:parties.parties.manage')->name('parties.store');
            Route::put('parties/{party}', [AdminController::class, 'updateParty'])->middleware('permission:parties.parties.manage')->name('parties.update');
            Route::delete('parties/{party}', [AdminController::class, 'destroyParty'])->middleware('permission:parties.parties.manage')->name('parties.destroy');
        });

        // Elections.
        Route::middleware('role:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin')->group(function (): void {
            Route::get('elections', [AdminController::class, 'elections'])->name('elections');
            Route::post('elections', [AdminController::class, 'storeElection'])->middleware('permission:elections.elections.manage')->name('elections.store');
            Route::put('elections/{election}', [AdminController::class, 'updateElection'])->middleware('permission:elections.elections.manage')->name('elections.update');
            Route::delete('elections/{election}', [AdminController::class, 'destroyElection'])->middleware('permission:elections.elections.manage')->name('elections.destroy');
        });

        // Candidates.
        Route::middleware('role:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent,viewer')->group(function (): void {
            Route::get('candidates', [AdminController::class, 'candidates'])->name('candidates');
        });

        // Submissions.
        Route::middleware('role:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent,viewer')->group(function (): void {
            Route::get('submissions', [AdminController::class, 'submissions'])->name('submissions');
        });

        // Agent assignments.
        Route::middleware('role:super_admin,admin,state_admin,lga_admin,situation_room_admin')->group(function (): void {
            Route::get('agent-assignments', [AgentAssignmentController::class, 'index'])->name('agent-assignments');
            Route::post('agent-assignments', [AgentAssignmentController::class, 'store'])->name('agent-assignments.store');
            Route::put('agent-assignments/{agent_assignment}', [AgentAssignmentController::class, 'update'])->name('agent-assignments.update');
            Route::delete('agent-assignments/{agent_assignment}', [AgentAssignmentController::class, 'destroy'])->name('agent-assignments.destroy');
        });

        // Audit logs.
        Route::middleware('role:super_admin,admin,security_admin,analyst_admin')->group(function (): void {
            Route::get('audit-logs', [AdminController::class, 'auditLogs'])->name('audit-logs');
        });

        // Analytics.
        Route::middleware('role:super_admin,admin,analyst_admin,state_admin,lga_admin,situation_room_admin')->group(function (): void {
            Route::get('analytics', [AdminController::class, 'analytics'])->name('analytics');
        });

        // Settings.
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::get('settings', [AdminController::class, 'settings'])->name('settings');
        });

        // States (state summary).
        Route::middleware('role:super_admin,admin,analyst_admin,state_admin')->group(function (): void {
            Route::get('states', [AdminController::class, 'states'])->name('states');
        });

        // LGAs.
        Route::middleware('role:super_admin,admin,analyst_admin,state_admin,lga_admin')->group(function (): void {
            Route::get('lgas', [AdminController::class, 'lgas'])->name('lgas');
        });

        // Geography (collation forms EC8A–EC8D).
        Route::middleware('role:super_admin,admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent')->group(function (): void {
            Route::get('geography', [AdminController::class, 'geography'])->name('geography');

            // EC8A — Polling Unit Results upload (Agent).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin,situation_room_admin,super_agent,agent')->group(function (): void {
                Route::get('ec8a', [AdminController::class, 'ec8a'])->name('ec8a');
                Route::post('ec8a', [AdminController::class, 'storeEc8a'])->name('ec8a.store');
            });

            // EC8B — Ward Summary upload (SuperAgent).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin,situation_room_admin,super_agent')->group(function (): void {
                Route::get('ec8b', [AdminController::class, 'ec8b'])->name('ec8b');
                Route::post('ec8b', [AdminController::class, 'storeEc8b'])->name('ec8b.store');
            });

            // EC8C — LGA Summary upload (LGAAdmin).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin')->group(function (): void {
                Route::get('ec8c', [AdminController::class, 'ec8c'])->name('ec8c');
                Route::post('ec8c', [AdminController::class, 'storeEc8c'])->name('ec8c.store');
            });

            // EC8D — State Summary upload (StateAdmin).
            Route::middleware('role:super_admin,admin,state_admin')->group(function (): void {
                Route::get('ec8d', [AdminController::class, 'ec8d'])->name('ec8d');
                Route::post('ec8d', [AdminController::class, 'storeEc8d'])->name('ec8d.store');
            });
        });
    });
});
