<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminRbacController;
use App\Http\Controllers\Admin\CivicAdminController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\HierarchyController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Assignment\AgentAssignmentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Discrepancy\DiscrepancyReportController;
use App\Http\Controllers\ElectionController;
use App\Http\Controllers\ElectionResultsController;
use App\Http\Controllers\Evidence\EvidenceUploadController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\ElectionExportController;
use App\Http\Controllers\LgaController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PollingUnitController;
use App\Http\Controllers\PublicContentController;
use App\Http\Controllers\SituationRoomController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\Submission\SubmitController;
use App\Http\Controllers\SubmissionReviewController;
use App\Http\Controllers\VolunteerController;
use App\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

Route::get('up', HealthController::class)->name('health');

Route::get('/', HomeController::class)->name('home');

Route::get('map', MapController::class)->name('map');

Route::get('analytics', AnalyticsController::class)->name('analytics');

Route::get('civicpolls', [PollController::class, 'index'])->name('civicpolls.index');
Route::post('civicpolls/{poll}/vote', [PollController::class, 'vote'])->middleware('throttle:6,1')->name('civicpolls.vote');
Route::get('simulate', [PublicContentController::class, 'simulate'])->name('simulate');
Route::get('for-media', [PublicContentController::class, 'forMedia'])->name('for-media');
Route::get('candidate-photos', [PublicContentController::class, 'candidatePhotos'])->name('candidate-photos.index');
Route::get('donate', [DonationController::class, 'create'])->name('donate.create');
Route::post('donate', [DonationController::class, 'store'])->middleware('throttle:6,1')->name('donate.store');

Route::get('communications', [PublicContentController::class, 'communications'])->name('communications');

Route::get('agents', [PublicContentController::class, 'agents'])->name('agents');

Route::get('elections', [ElectionController::class, 'index'])->name('elections.index');
Route::get('elections/{election}/export.csv', [ElectionExportController::class, 'csv'])->middleware('throttle:60,1')->name('elections.export.csv');
Route::get('elections/{election}/export.json', [ElectionExportController::class, 'json'])->middleware('throttle:60,1')->name('elections.export.json');
Route::get('elections/{election}', [ElectionController::class, 'show'])->name('elections.show');
Route::get('elections/{election}/states/{state}', [ElectionResultsController::class, 'state'])->name('elections.results.state');
Route::get('elections/{election}/lgas/{lga}', [ElectionResultsController::class, 'lga'])->name('elections.results.lga');
Route::get('elections/{election}/wards/{ward}', [ElectionResultsController::class, 'ward'])->name('elections.results.ward');
Route::get('elections/{election}/polling-units/{polling_unit}', [ElectionResultsController::class, 'pollingUnit'])->name('elections.results.polling-unit');

Route::get('states/{state}', [StateController::class, 'show'])->name('states.show');
Route::get('lgas/{lga}', [LgaController::class, 'show'])->name('lgas.show');
Route::get('wards/{ward}', [WardController::class, 'show'])->name('wards.show');
Route::get('polling-units/{polling_unit}', [PollingUnitController::class, 'show'])->name('polling-units.show');

Route::get('volunteer', [VolunteerController::class, 'create'])->name('volunteer.create');
Route::post('volunteer', [VolunteerController::class, 'store'])->middleware('throttle:6,1')->name('volunteer.store');
Route::get('contact', [ContactController::class, 'create'])->name('contact.create');
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:6,1')->name('contact.store');
Route::get('faq', [PublicContentController::class, 'faq'])->name('faq');
Route::get('privacy', [PublicContentController::class, 'privacy'])->name('privacy');
Route::get('terms', [PublicContentController::class, 'terms'])->name('terms');
Route::get('coverage', [PublicContentController::class, 'coverage'])->name('coverage');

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

    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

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
        Route::post('rbac/inherit', [AdminRbacController::class, 'inheritRolePermission'])->name('rbac.inherit');
        Route::post('rbac/bulk', [AdminRbacController::class, 'bulkUpdate'])->name('rbac.bulk');
        Route::post('rbac/roles', [AdminRbacController::class, 'createRole'])->name('rbac.roles.store');
        Route::post('rbac/roles/{role}/reset', [AdminRbacController::class, 'resetRole'])->name('rbac.roles.reset');
        Route::delete('rbac/roles/{role}', [AdminRbacController::class, 'deleteRole'])->name('rbac.roles.destroy');
        Route::get('users', [AdminRbacController::class, 'users'])->name('rbac.users');
        Route::get('civic/volunteers', [CivicAdminController::class, 'volunteers'])->middleware('permission:volunteers.volunteers.view')->name('civic.volunteers.index');
        Route::put('civic/volunteers/{application}', [CivicAdminController::class, 'updateVolunteer'])->middleware('permission:volunteers.volunteers.manage')->name('civic.volunteers.update');
        Route::get('civic/contacts', [CivicAdminController::class, 'contacts'])->middleware('permission:contact.contact.view')->name('civic.contacts.index');
        Route::put('civic/contacts/{message}', [CivicAdminController::class, 'updateContact'])->middleware('permission:contact.contact.manage')->name('civic.contacts.update');
        Route::delete('civic/contacts/{message}', [CivicAdminController::class, 'destroyContact'])->middleware('permission:contact.contact.manage')->name('civic.contacts.destroy');
        Route::get('civic/content', [CivicAdminController::class, 'content'])->middleware('permission:content.content.view')->name('civic.content.index');
        Route::post('civic/faqs', [CivicAdminController::class, 'storeFaq'])->middleware('permission:content.content.manage')->name('civic.faqs.store');
        Route::put('civic/faqs/{faq}', [CivicAdminController::class, 'updateFaq'])->middleware('permission:content.content.manage')->name('civic.faqs.update');
        Route::delete('civic/faqs/{faq}', [CivicAdminController::class, 'destroyFaq'])->middleware('permission:content.content.manage')->name('civic.faqs.destroy');
        Route::post('civic/media', [CivicAdminController::class, 'storeMedia'])->middleware('permission:content.content.manage')->name('civic.media.store');
        Route::put('civic/media/{media}', [CivicAdminController::class, 'updateMedia'])->middleware('permission:content.content.manage')->name('civic.media.update');
        Route::delete('civic/media/{media}', [CivicAdminController::class, 'destroyMedia'])->middleware('permission:content.content.manage')->name('civic.media.destroy');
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
            ->middleware('role-permission:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent,viewer|roles.permissions.manage')
            ->name('dashboard');

        // Hierarchy (any signed-in officer).
        Route::get('hierarchy', fn () => \Inertia\Inertia::render('admin/hierarchy'))->name('hierarchy');
        Route::get('hierarchy/chain', [HierarchyController::class, 'chain'])->name('hierarchy.chain');
        Route::get('hierarchy/tree', [HierarchyController::class, 'tree'])->name('hierarchy.tree');
        Route::get('hierarchy/directory', [HierarchyController::class, 'directory'])->name('hierarchy.directory');
        Route::get('hierarchy/oversight', [HierarchyController::class, 'oversight'])->name('hierarchy.oversight');

        // Two-way messaging inside the command chain.
        Route::get('messages', [MessageController::class, 'index'])->name('messages');
        Route::post('messages', [MessageController::class, 'store'])->name('messages.store');

        // Recent EC8 uploads in the officer's scope (proof links).
        Route::get('ec8/forms', [AdminController::class, 'ec8Forms'])->name('ec8.forms');

        // Only super/main admins may remove a collation form (after which
        // the assigned agent re-uploads it).
        Route::delete('ec8/forms/{collationForm}', [AdminController::class, 'destroyEc8Form'])
            ->middleware('permission:submissions.submissions.manage')
            ->name('ec8.forms.destroy');

        // Users — super_admin + admin. Enrollment is also opened to scoped
        // team managers (state/LGA/ward heads) via users.team.* permissions;
        // the controller still enforces placement visibility on every action.
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::get('users', [AdminController::class, 'users'])->name('users');
            Route::post('users', [AdminController::class, 'storeUser'])->name('users.store');
            Route::put('users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
            Route::delete('users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
        });

        Route::middleware([])->group(function (): void {
            // Enrollment console — full agent/officer onboarding.
            Route::get('enrollment', [EnrollmentController::class, 'index'])->middleware('role-permission:super_admin,admin|users.users.view|users.team.view|users.team.manage')->name('enrollment');
            Route::post('enrollment', [EnrollmentController::class, 'store'])->middleware('role-permission:super_admin,admin|users.users.manage|users.team.manage')->name('enrollment.store');
            Route::put('enrollment/{user}', [EnrollmentController::class, 'update'])->middleware('role-permission:super_admin,admin|users.users.manage|users.team.manage')->name('enrollment.update');
            Route::post('enrollment/{user}/credentials', [EnrollmentController::class, 'reissueCredentials'])->middleware('role-permission:super_admin,admin|users.users.manage|users.team.manage')->name('enrollment.credentials');
            Route::post('enrollment/{user}/status', [EnrollmentController::class, 'toggleStatus'])->middleware('role-permission:super_admin,admin|users.users.manage|users.team.manage')->name('enrollment.status');
            Route::delete('enrollment/{user}', [EnrollmentController::class, 'destroy'])->middleware('role-permission:super_admin,admin|users.users.manage|users.team.manage')->name('enrollment.destroy');
            // Cascading-select feed for the enrollment form. Kept off
            // /admin/geography, which is the geography console page.
            Route::get('enrollment/geography', [EnrollmentController::class, 'geographyData'])->middleware('role-permission:super_admin,admin|users.users.view|users.team.view|users.team.manage')->name('enrollment.geography');
        });

        // RBAC — permission-gated so temporary grants and custom roles work.
        Route::middleware('permission:roles.permissions.manage')->group(function (): void {
            Route::get('rbac', [AdminController::class, 'rbac'])->name('rbac');
        });

        Route::middleware([])->group(function (): void {
            Route::get('volunteers', [CivicAdminController::class, 'volunteers'])->middleware('role-permission:super_admin,admin|volunteers.volunteers.view')->name('volunteers');
            Route::get('contacts', [CivicAdminController::class, 'contacts'])->middleware('role-permission:super_admin,admin|contact.contact.view')->name('contacts');
            Route::get('content', [CivicAdminController::class, 'content'])->middleware('role-permission:super_admin,admin|content.content.view')->name('content');
        });

        // Parties.
        Route::middleware([])->group(function (): void {
            Route::get('parties', [AdminController::class, 'parties'])->middleware('role-permission:super_admin,admin,party_admin,analyst_admin|parties.parties.view')->name('parties');
            Route::post('parties', [AdminController::class, 'storeParty'])->middleware('permission:parties.parties.manage')->name('parties.store');
            Route::put('parties/{party}', [AdminController::class, 'updateParty'])->middleware('permission:parties.parties.manage')->name('parties.update');
            Route::delete('parties/{party}', [AdminController::class, 'destroyParty'])->middleware('permission:parties.parties.manage')->name('parties.destroy');
        });

        // Elections.
        Route::middleware([])->group(function (): void {
            Route::get('elections', [AdminController::class, 'elections'])->middleware('role-permission:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin|elections.elections.view')->name('elections');
            Route::post('elections', [AdminController::class, 'storeElection'])->middleware('permission:elections.elections.manage')->name('elections.store');
            Route::put('elections/{election}', [AdminController::class, 'updateElection'])->middleware('permission:elections.elections.manage')->name('elections.update');
            Route::delete('elections/{election}', [AdminController::class, 'destroyElection'])->middleware('permission:elections.elections.manage')->name('elections.destroy');
        });

        // Candidates.
        Route::middleware([])->group(function (): void {
            Route::get('candidates', [AdminController::class, 'candidates'])->middleware('role-permission:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,viewer|candidates.candidates.view')->name('candidates');
            Route::post('candidates', [AdminController::class, 'storeCandidate'])->middleware('permission:candidates.candidates.manage')->name('candidates.store');
            Route::put('candidates/{candidate}', [AdminController::class, 'updateCandidate'])->middleware('permission:candidates.candidates.manage')->name('candidates.update');
            Route::delete('candidates/{candidate}', [AdminController::class, 'destroyCandidate'])->middleware('permission:candidates.candidates.manage')->name('candidates.destroy');
        });

        // Submissions.
        Route::middleware([])->group(function (): void {
            Route::get('submissions', [AdminController::class, 'submissions'])->middleware('role-permission:super_admin,admin,party_admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent,viewer|submissions.submissions.view|submissions.submissions.create')->name('submissions');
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
        Route::middleware([])->group(function (): void {
            Route::get('analytics', [AdminController::class, 'analytics'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin,lga_admin,situation_room_admin|analytics.analytics.view')->name('analytics');
        });

        // Settings.
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::get('settings', [AdminController::class, 'settings'])->name('settings');
            Route::put('settings', [AdminController::class, 'updateSettings'])->middleware('permission:settings.settings.manage')->name('settings.update');
        });

        // LGAs.
        Route::middleware([])->group(function (): void {
            Route::get('lgas', [AdminController::class, 'lgas'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin,lga_admin|lga_summary.lga_summary.view')->name('lgas');
            Route::post('lgas', [AdminController::class, 'storeLga'])->middleware('role:super_admin,admin')->name('lgas.store');
            Route::put('lgas/{lga}', [AdminController::class, 'updateLga'])->middleware('role:super_admin,admin')->name('lgas.update');
            Route::delete('lgas/{lga}', [AdminController::class, 'destroyLga'])->middleware('role:super_admin,admin')->name('lgas.destroy');
        });

        // Wards.
        Route::middleware([])->group(function (): void {
            Route::get('wards', [AdminController::class, 'wards'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin,lga_admin|lga_summary.lga_summary.view')->name('wards');
            Route::post('wards', [AdminController::class, 'storeWard'])->middleware('role:super_admin,admin')->name('wards.store');
            Route::put('wards/{ward}', [AdminController::class, 'updateWard'])->middleware('role:super_admin,admin')->name('wards.update');
            Route::delete('wards/{ward}', [AdminController::class, 'destroyWard'])->middleware('role:super_admin,admin')->name('wards.destroy');
        });

        // Polling Units.
        Route::middleware([])->group(function (): void {
            Route::get('polling-units', [AdminController::class, 'pollingUnits'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent|geography.geography.view')->name('polling-units');
            Route::post('polling-units', [AdminController::class, 'storePollingUnit'])->middleware('role:super_admin,admin')->name('polling-units.store');
            Route::put('polling-units/{polling_unit}', [AdminController::class, 'updatePollingUnit'])->middleware('role:super_admin,admin')->name('polling-units.update');
            Route::delete('polling-units/{polling_unit}', [AdminController::class, 'destroyPollingUnit'])->middleware('role:super_admin,admin')->name('polling-units.destroy');
        });

        // States (full CRUD).
        Route::middleware([])->group(function (): void {
            Route::get('states', [AdminController::class, 'states'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin|state_summary.state_summary.view')->name('states');
            Route::post('states', [AdminController::class, 'storeState'])->middleware('role:super_admin,admin')->name('states.store');
            Route::put('states/{state}', [AdminController::class, 'updateState'])->middleware('role:super_admin,admin')->name('states.update');
            Route::delete('states/{state}', [AdminController::class, 'destroyState'])->middleware('role:super_admin,admin')->name('states.destroy');
        });

        // Geography (collation forms EC8A–EC8D).
        Route::middleware([])->group(function (): void {
            Route::get('geography', [AdminController::class, 'geography'])->middleware('role-permission:super_admin,admin,analyst_admin,state_admin,lga_admin,situation_room_admin,super_agent,agent|geography.geography.view')->name('geography');

            // EC8A — Polling Unit Results upload (Agent).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin,situation_room_admin,super_agent,agent')->group(function (): void {
                Route::get('ec8a', [AdminController::class, 'ec8a'])->middleware('permission:polling_unit_results.polling_unit_results.upload_ec8a')->name('ec8a');
                Route::post('ec8a', [AdminController::class, 'storeEc8a'])->middleware('permission:polling_unit_results.polling_unit_results.upload_ec8a')->name('ec8a.store');
            });

            // EC8B — Ward Summary upload (SuperAgent).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin,situation_room_admin,super_agent')->group(function (): void {
                Route::get('ec8b', [AdminController::class, 'ec8b'])->middleware('permission:ward_summary.ward_summary.upload_ec8b')->name('ec8b');
                Route::post('ec8b', [AdminController::class, 'storeEc8b'])->middleware('permission:ward_summary.ward_summary.upload_ec8b')->name('ec8b.store');
            });

            // EC8C — LGA Summary upload (LGAAdmin).
            Route::middleware('role:super_admin,admin,state_admin,lga_admin')->group(function (): void {
                Route::get('ec8c', [AdminController::class, 'ec8c'])->middleware('permission:lga_summary.lga_summary.upload_ec8c')->name('ec8c');
                Route::post('ec8c', [AdminController::class, 'storeEc8c'])->middleware('permission:lga_summary.lga_summary.upload_ec8c')->name('ec8c.store');
            });

            // EC8D — State Summary upload (StateAdmin).
            Route::middleware('role:super_admin,admin,state_admin')->group(function (): void {
                Route::get('ec8d', [AdminController::class, 'ec8d'])->middleware('permission:state_summary.state_summary.upload_ec8d')->name('ec8d');
                Route::post('ec8d', [AdminController::class, 'storeEc8d'])->middleware('permission:state_summary.state_summary.upload_ec8d')->name('ec8d.store');
            });

            // EC8E — National collation (super_admin/admin only, permission-gated).
            Route::get('ec8e', [AdminController::class, 'ec8e'])->middleware('permission:national_summary.national_summary.upload_ec8e')->name('ec8e');
            Route::post('ec8e', [AdminController::class, 'storeEc8e'])->middleware('permission:national_summary.national_summary.upload_ec8e')->name('ec8e.store');
        });
    });
});
