<?php

use App\Http\Controllers\AssetSettingsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EquipmentServiceController;
use App\Http\Controllers\InstalledEquipmentController;
use App\Http\Controllers\OilOverviewController;
use App\Http\Controllers\OilSampleController;
use App\Http\Controllers\OilSamplePointController;
use App\Http\Controllers\OilSettingsController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\PlatformUpdateController;
use App\Http\Controllers\CronJobController;
use App\Http\Controllers\CoreSettingController;
use App\Http\Controllers\ClientAssetController;
use App\Http\Controllers\ClientContactController;
use App\Http\Controllers\ClientPhotoController;
use App\Http\Controllers\ClientPlantController;
use App\Http\Controllers\ClientSiteController;
use App\Http\Controllers\ContactRoleController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\GoogleApiSettingController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleTrackingController;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\ForcePasswordChange;
use Illuminate\Support\Facades\Route;

Route::get('/install', [InstallController::class, 'index'])->name('install.index');
Route::post('/install', [InstallController::class, 'install'])->name('install.run');

Route::middleware([EnsureInstalled::class])->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');

    Route::get('/attendance-email-import/{key}', [AttendanceController::class, 'fetchEmailByKey'])->name('attendance.email.cron');
    Route::get('/document-reminders/send/{key}', [EmployeeDocumentController::class, 'sendReminderSummary'])->name('employee_documents.reminders.cron');
    Route::get('/vehicle-tracking/sync/{key}', [VehicleTrackingController::class, 'cron'])->name('vehicle_tracking.cron');

    Route::middleware(['auth'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/password', [AuthController::class, 'showPassword'])->name('password.edit');
        Route::put('/password', [AuthController::class, 'updatePassword'])->name('password.update');

        Route::middleware([ForcePasswordChange::class])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])
            ->middleware(CheckPermission::class . ':dashboard.view')
            ->name('dashboard');
        Route::get('/dashboard/edit', [DashboardController::class, 'edit'])
            ->middleware(CheckPermission::class . ':dashboard.customize')
            ->name('dashboard.edit');
        Route::put('/dashboard', [DashboardController::class, 'update'])
            ->middleware(CheckPermission::class . ':dashboard.customize')
            ->name('dashboard.update');
        Route::get('/dashboard/quick-actions', [DashboardController::class, 'editQuickActions'])
            ->middleware(CheckPermission::class . ':dashboard.quick_actions.manage')
            ->name('dashboard.quick_actions.edit');
        Route::put('/dashboard/quick-actions', [DashboardController::class, 'updateQuickActions'])
            ->middleware(CheckPermission::class . ':dashboard.quick_actions.manage')
            ->name('dashboard.quick_actions.update');

        // Update Manager: install GitHub releases and switch between installed versions.
        Route::middleware(CheckPermission::class . ':platform_updates.manage')
            ->prefix('settings/updates')
            ->controller(PlatformUpdateController::class)
            ->group(function () {
                Route::get('/', 'index')->name('platform_updates.index');
                Route::post('/check', 'check')->name('platform_updates.check');
                Route::post('/token', 'saveToken')->name('platform_updates.token');
                Route::post('/install', 'install')->name('platform_updates.install');
                Route::post('/rollback', 'rollback')->name('platform_updates.rollback');
                Route::post('/recovery-key', 'newRecoveryKey')->name('platform_updates.recovery_key');
                Route::post('/dismiss', 'dismiss')->name('platform_updates.dismiss');
                Route::get('/finish/{token}', 'finish')->name('platform_updates.finish');
            });

        Route::get('/updates/v1-1', [UpdateController::class, 'v11'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_1');
        Route::post('/updates/v1-1', [UpdateController::class, 'applyV11'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_1.apply');

        Route::get('/updates/v1-2', [UpdateController::class, 'v12'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_2');
        Route::post('/updates/v1-2', [UpdateController::class, 'applyV12'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_2.apply');

        Route::get('/updates/v1-3', [UpdateController::class, 'v13'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_3');
        Route::post('/updates/v1-3', [UpdateController::class, 'applyV13'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_3.apply');

        Route::get('/updates/v1-4', [UpdateController::class, 'v14'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_4');
        Route::post('/updates/v1-4', [UpdateController::class, 'applyV14'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_4.apply');

        Route::get('/updates/v1-5', [UpdateController::class, 'v15'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_5');
        Route::post('/updates/v1-5', [UpdateController::class, 'applyV15'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_5.apply');

        Route::get('/updates/v1-6', [UpdateController::class, 'v16'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_6');
        Route::post('/updates/v1-6', [UpdateController::class, 'applyV16'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_6.apply');

        Route::get('/updates/v1-7', [UpdateController::class, 'v17'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_7');
        Route::post('/updates/v1-7', [UpdateController::class, 'applyV17'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v1_7.apply');

        Route::get('/updates/v2-5', [UpdateController::class, 'v25'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5');
        Route::post('/updates/v2-5', [UpdateController::class, 'applyV25'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5.apply');

        Route::get('/updates/v2-5-2', [UpdateController::class, 'v252'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5_2');
        Route::post('/updates/v2-5-2', [UpdateController::class, 'applyV252'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5_2.apply');

        Route::get('/updates/v2-5-3', [UpdateController::class, 'v253'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5_3');
        Route::post('/updates/v2-5-3', [UpdateController::class, 'applyV253'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_5_3.apply');


        Route::get('/updates/v2-6', [UpdateController::class, 'v26'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6');
        Route::post('/updates/v2-6', [UpdateController::class, 'applyV26'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6.apply');

        Route::get('/updates/v2-6-1', [UpdateController::class, 'v261'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_1');
        Route::post('/updates/v2-6-1', [UpdateController::class, 'applyV261'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_1.apply');

        Route::get('/updates/v2-6-2', [UpdateController::class, 'v262'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_2');
        Route::post('/updates/v2-6-2', [UpdateController::class, 'applyV262'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_2.apply');

        Route::get('/updates/v2-6-3', [UpdateController::class, 'v263'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_3');
        Route::post('/updates/v2-6-3', [UpdateController::class, 'applyV263'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_3.apply');

        Route::get('/updates/v2-6-4', [UpdateController::class, 'v264'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_4');
        Route::post('/updates/v2-6-4', [UpdateController::class, 'applyV264'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_4.apply');

        Route::get('/updates/v2-6-5', [UpdateController::class, 'v265'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_5');
        Route::post('/updates/v2-6-5', [UpdateController::class, 'applyV265'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_5.apply');

        Route::get('/updates/v2-6-6', [UpdateController::class, 'v266'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_6');
        Route::post('/updates/v2-6-6', [UpdateController::class, 'applyV266'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_6.apply');


        Route::get('/updates/v2-6-7', [UpdateController::class, 'v267'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_7');
        Route::post('/updates/v2-6-7', [UpdateController::class, 'applyV267'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_7.apply');

        Route::get('/updates/v2-6-8', [UpdateController::class, 'v268'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_8');
        Route::post('/updates/v2-6-8', [UpdateController::class, 'applyV268'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_8.apply');

        Route::get('/updates/v2-6-9', [UpdateController::class, 'v269'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_9');
        Route::post('/updates/v2-6-9', [UpdateController::class, 'applyV269'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_9.apply');

        Route::get('/updates/v2-6-10', [UpdateController::class, 'v2610'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_10');
        Route::post('/updates/v2-6-10', [UpdateController::class, 'applyV2610'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_10.apply');

        Route::get('/updates/v2-6-11', [UpdateController::class, 'v2611'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_11');
        Route::post('/updates/v2-6-11', [UpdateController::class, 'applyV2611'])
            ->middleware(CheckPermission::class . ':settings.manage')
            ->name('updates.v2_6_11.apply');

        Route::get('/profile', [ProfileController::class, 'show'])
            ->middleware(CheckPermission::class . ':profile.view')
            ->name('profile.show');

        Route::get('/cron-jobs', [CronJobController::class, 'index'])
            ->middleware(CheckPermission::class . ':cron_jobs.view')
            ->name('cron_jobs.index');
        Route::post('/cron-jobs/attendance-email-import', [CronJobController::class, 'runAttendanceEmailImport'])
            ->middleware(CheckPermission::class . ':cron_jobs.run')
            ->name('cron_jobs.attendance_email_import');

        Route::get('/settings/core', [CoreSettingController::class, 'index'])
            ->middleware(CheckPermission::class . ':core_settings.view')
            ->name('core_settings.index');
        Route::put('/settings/core', [CoreSettingController::class, 'update'])
            ->middleware(CheckPermission::class . ':core_settings.manage')
            ->name('core_settings.update');

        Route::get('/settings/google-api', [GoogleApiSettingController::class, 'index'])
            ->middleware(CheckPermission::class . ':google_api_settings.view')
            ->name('google_api_settings.index');
        Route::put('/settings/google-api', [GoogleApiSettingController::class, 'update'])
            ->middleware(CheckPermission::class . ':google_api_settings.manage')
            ->name('google_api_settings.update');


        Route::get('/settings/vehicle-tracking', [VehicleTrackingController::class, 'settings'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.settings.view')
            ->name('vehicle_tracking.settings');
        Route::put('/settings/vehicle-tracking', [VehicleTrackingController::class, 'updateSettings'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.settings.manage')
            ->name('vehicle_tracking.settings.update');
        Route::post('/settings/vehicle-tracking/test', [VehicleTrackingController::class, 'test'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.settings.manage')
            ->name('vehicle_tracking.settings.test');

        Route::get('/settings/leave-types', [LeaveTypeController::class, 'index'])
            ->middleware(CheckPermission::class . ':leave_types.view')
            ->name('leave_types.index');
        Route::get('/settings/leave-types/create', [LeaveTypeController::class, 'create'])
            ->middleware(CheckPermission::class . ':leave_types.manage')
            ->name('leave_types.create');
        Route::post('/settings/leave-types', [LeaveTypeController::class, 'store'])
            ->middleware(CheckPermission::class . ':leave_types.manage')
            ->name('leave_types.store');
        Route::get('/settings/leave-types/{leaveType}/edit', [LeaveTypeController::class, 'edit'])
            ->middleware(CheckPermission::class . ':leave_types.manage')
            ->name('leave_types.edit');
        Route::put('/settings/leave-types/{leaveType}', [LeaveTypeController::class, 'update'])
            ->middleware(CheckPermission::class . ':leave_types.manage')
            ->name('leave_types.update');
        Route::delete('/settings/leave-types/{leaveType}', [LeaveTypeController::class, 'destroy'])
            ->middleware(CheckPermission::class . ':leave_types.manage')
            ->name('leave_types.destroy');

        Route::get('/employee-documents/reminders', [EmployeeDocumentController::class, 'reminders'])
            ->middleware(CheckPermission::class . ':employee_documents.view')
            ->name('employee_documents.reminders');

        Route::get('/calendar', [CalendarController::class, 'index'])
            ->middleware(CheckPermission::class . ':calendar.view')
            ->name('calendar.index');

        Route::get('/leave', [LeaveRequestController::class, 'index'])
            ->middleware(CheckPermission::class . ':leave.view')
            ->name('leave.index');
        Route::get('/leave/create', [LeaveRequestController::class, 'create'])
            ->middleware(CheckPermission::class . ':leave.create')
            ->name('leave.create');
        Route::post('/leave', [LeaveRequestController::class, 'store'])
            ->middleware(CheckPermission::class . ':leave.create')
            ->name('leave.store');
        Route::get('/leave/{leaveRequest}', [LeaveRequestController::class, 'show'])
            ->middleware(CheckPermission::class . ':leave.view')
            ->name('leave.show');
        Route::post('/leave/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])
            ->middleware(CheckPermission::class . ':leave.manage')
            ->name('leave.approve');
        Route::post('/leave/{leaveRequest}/decline', [LeaveRequestController::class, 'decline'])
            ->middleware(CheckPermission::class . ':leave.manage')
            ->name('leave.decline');
        Route::post('/leave/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])
            ->middleware(CheckPermission::class . ':leave.view')
            ->name('leave.cancel');

        Route::get('/vehicle-tracking', [VehicleTrackingController::class, 'index'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.view')
            ->name('vehicle_tracking.index');
        Route::post('/vehicle-tracking/sync', [VehicleTrackingController::class, 'sync'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.sync')
            ->name('vehicle_tracking.sync');

        Route::get('/vehicles/reminders', [VehicleController::class, 'reminders'])
            ->middleware(CheckPermission::class . ':vehicle.reminders.view')
            ->name('vehicles.reminders');
        Route::get('/vehicles/service-reminders', [VehicleController::class, 'serviceReminders'])
            ->middleware(CheckPermission::class . ':vehicle.service.reminders.view')
            ->name('vehicles.service_reminders');
        Route::get('/vehicles', [VehicleController::class, 'index'])
            ->middleware(CheckPermission::class . ':vehicle.view')
            ->name('vehicles.index');
        Route::get('/vehicles/create', [VehicleController::class, 'create'])
            ->middleware(CheckPermission::class . ':vehicle.create')
            ->name('vehicles.create');
        Route::post('/vehicles', [VehicleController::class, 'store'])
            ->middleware(CheckPermission::class . ':vehicle.create')
            ->name('vehicles.store');
        Route::get('/vehicles/fuel/create', [VehicleController::class, 'fuelSelect'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.manage')
            ->name('vehicles.fuel.select');
        Route::post('/vehicles/fuel/create', [VehicleController::class, 'fuelSelectProceed'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.manage')
            ->name('vehicles.fuel.select.proceed');
        Route::get('/vehicle/fuel/create', [VehicleController::class, 'fuelSelect'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.manage');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
            ->middleware(CheckPermission::class . ':vehicle.view')
            ->name('vehicles.show');
        Route::get('/vehicle', [VehicleController::class, 'index'])
            ->middleware(CheckPermission::class . ':vehicle.view');
        Route::get('/vehicle/{vehicle}', [VehicleController::class, 'show'])
            ->middleware(CheckPermission::class . ':vehicle.view');
        Route::post('/vehicles/{vehicle}/tracking/sync', [VehicleTrackingController::class, 'syncVehicle'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.sync')
            ->name('vehicles.tracking.sync');
        Route::put('/vehicles/{vehicle}/tracking/link', [VehicleTrackingController::class, 'updateVehicleLink'])
            ->middleware(CheckPermission::class . ':vehicle_tracking.link')
            ->name('vehicles.tracking.link');
        Route::get('/vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])
            ->middleware(CheckPermission::class . ':vehicle.edit')
            ->name('vehicles.edit');
        Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])
            ->middleware(CheckPermission::class . ':vehicle.edit')
            ->name('vehicles.update');
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])
            ->middleware(CheckPermission::class . ':vehicle.edit')
            ->name('vehicles.destroy');
        Route::post('/vehicles/{vehicle}/assign', [VehicleController::class, 'assign'])
            ->middleware(CheckPermission::class . ':vehicle.assign')
            ->name('vehicles.assign');
        Route::post('/vehicles/{vehicle}/unassign', [VehicleController::class, 'unassign'])
            ->middleware(CheckPermission::class . ':vehicle.assign')
            ->name('vehicles.unassign');
        Route::get('/vehicles/{vehicle}/fuel/create', [VehicleController::class, 'fuelCreate'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.manage')
            ->name('vehicles.fuel.create');
        Route::post('/vehicles/{vehicle}/fuel', [VehicleController::class, 'fuelStore'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.manage')
            ->name('vehicles.fuel.store');
        Route::get('/vehicles/{vehicle}/fuel/import', [VehicleController::class, 'fuelImport'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.import')
            ->name('vehicles.fuel.import');
        Route::post('/vehicles/{vehicle}/fuel/import', [VehicleController::class, 'fuelImportStore'])
            ->middleware(CheckPermission::class . ':vehicle.fuel.import')
            ->name('vehicles.fuel.import.store');
        Route::get('/vehicles/{vehicle}/services/create', [VehicleController::class, 'serviceCreate'])
            ->middleware(CheckPermission::class . ':vehicle.service.manage')
            ->name('vehicles.services.create');
        Route::post('/vehicles/{vehicle}/services', [VehicleController::class, 'serviceStore'])
            ->middleware(CheckPermission::class . ':vehicle.service.manage')
            ->name('vehicles.services.store');
        Route::get('/vehicles/{vehicle}/documents/create', [VehicleController::class, 'documentCreate'])
            ->middleware(CheckPermission::class . ':vehicle.documents.upload')
            ->name('vehicles.documents.create');
        Route::post('/vehicles/{vehicle}/documents', [VehicleController::class, 'documentStore'])
            ->middleware(CheckPermission::class . ':vehicle.documents.upload')
            ->name('vehicles.documents.store');
        Route::get('/vehicle-documents/{document}/download', [VehicleController::class, 'documentDownload'])
            ->middleware(CheckPermission::class . ':vehicle.documents.view')
            ->name('vehicles.documents.download');
        Route::patch('/vehicle-documents/{document}/inactive', [VehicleController::class, 'documentInactive'])
            ->middleware(CheckPermission::class . ':vehicle.documents.manage')
            ->name('vehicles.documents.inactive');

        Route::get('/attendance', [AttendanceController::class, 'index'])
            ->middleware(CheckPermission::class . ':attendance.view')
            ->name('attendance.index');
        Route::get('/attendance/upload', [AttendanceController::class, 'upload'])
            ->middleware(CheckPermission::class . ':attendance.import')
            ->name('attendance.upload');
        Route::post('/attendance/upload', [AttendanceController::class, 'importUpload'])
            ->middleware(CheckPermission::class . ':attendance.import')
            ->name('attendance.import');
        Route::get('/attendance/manual-upload', [AttendanceController::class, 'manualUpload'])
            ->middleware(CheckPermission::class . ':attendance.manual_upload')
            ->name('attendance.manual_upload');
        Route::post('/attendance/manual-upload', [AttendanceController::class, 'importManualUpload'])
            ->middleware(CheckPermission::class . ':attendance.manual_upload')
            ->name('attendance.manual_import');
        Route::post('/attendance/email/fetch', [AttendanceController::class, 'fetchEmail'])
            ->middleware(CheckPermission::class . ':attendance.import')
            ->name('attendance.email.fetch');
        Route::get('/attendance/imports', [AttendanceController::class, 'imports'])
            ->middleware(CheckPermission::class . ':attendance.view_all')
            ->name('attendance.imports');
        Route::get('/attendance/{attendanceDay}', [AttendanceController::class, 'show'])
            ->middleware(CheckPermission::class . ':attendance.view')
            ->name('attendance.show');


        // Clients (v3.3.0): Client > Site > Plant, with contacts on sites and plants.
        // Salespeople have clients.view and clients.create only (add-only),
        // and see only the clients they added (Customer::scopeVisibleTo()).
        $clients = fn (string $permission) => CheckPermission::class . ':' . $permission;
        Route::get('/clients', [CustomerController::class, 'index'])->middleware($clients('clients.view'))->name('clients.index');
        Route::get('/clients/create', [CustomerController::class, 'create'])->middleware($clients('clients.create'))->name('clients.create');
        Route::get('/clients/similar', [CustomerController::class, 'similar'])->middleware($clients('clients.create'))->name('clients.similar');
        Route::post('/clients', [CustomerController::class, 'store'])->middleware($clients('clients.create'))->name('clients.store');
        Route::post('/clients/restore/{type}/{id}', [CustomerController::class, 'restore'])->middleware($clients('clients.restore'))
            ->whereIn('type', ['client', 'site', 'plant', 'contact', 'asset', 'equipment', 'service', 'photo', 'sample_point', 'oil_sample'])->whereNumber('id')->name('clients.restore');
        Route::get('/clients/{customer}', [CustomerController::class, 'show'])->middleware($clients('clients.view'))->name('clients.show');
        Route::get('/clients/{customer}/edit', [CustomerController::class, 'edit'])->middleware($clients('clients.edit'))->name('clients.edit');
        Route::put('/clients/{customer}', [CustomerController::class, 'update'])->middleware($clients('clients.edit'))->name('clients.update');
        Route::delete('/clients/{customer}', [CustomerController::class, 'destroy'])->middleware($clients('clients.delete'))->name('clients.destroy');
        Route::get('/clients/{customer}/history', [CustomerController::class, 'history'])->middleware($clients('clients.edit'))->name('clients.history');

        Route::get('/clients/{customer}/sites/create', [ClientSiteController::class, 'create'])->middleware($clients('clients.create'))->name('clients.sites.create');
        Route::post('/clients/{customer}/sites', [ClientSiteController::class, 'store'])->middleware($clients('clients.create'))->name('clients.sites.store');
        Route::get('/clients/{customer}/sites/{site}/edit', [ClientSiteController::class, 'edit'])->middleware($clients('clients.edit'))->name('clients.sites.edit');
        Route::put('/clients/{customer}/sites/{site}', [ClientSiteController::class, 'update'])->middleware($clients('clients.edit'))->name('clients.sites.update');
        Route::delete('/clients/{customer}/sites/{site}', [ClientSiteController::class, 'destroy'])->middleware($clients('clients.delete'))->name('clients.sites.destroy');

        Route::get('/clients/{customer}/sites/{site}/plants/create', [ClientPlantController::class, 'create'])->middleware($clients('clients.create'))->name('clients.plants.create');
        Route::post('/clients/{customer}/sites/{site}/plants', [ClientPlantController::class, 'store'])->middleware($clients('clients.create'))->name('clients.plants.store');
        Route::get('/clients/{customer}/plants/{plant}', [ClientPlantController::class, 'show'])->middleware($clients('clients.view'))->name('clients.plants.show');
        Route::get('/clients/{customer}/plants/{plant}/edit', [ClientPlantController::class, 'edit'])->middleware($clients('clients.edit'))->name('clients.plants.edit');
        Route::put('/clients/{customer}/plants/{plant}', [ClientPlantController::class, 'update'])->middleware($clients('clients.edit'))->name('clients.plants.update');
        Route::delete('/clients/{customer}/plants/{plant}', [ClientPlantController::class, 'destroy'])->middleware($clients('clients.delete'))->name('clients.plants.destroy');

        Route::get('/clients/{customer}/sites/{site}/contacts/create', [ClientContactController::class, 'create'])->middleware($clients('clients.create'))->name('clients.contacts.create');
        Route::post('/clients/{customer}/sites/{site}/contacts', [ClientContactController::class, 'store'])->middleware($clients('clients.create'))->name('clients.contacts.store');
        Route::get('/clients/{customer}/contacts/{contact}/edit', [ClientContactController::class, 'edit'])->middleware($clients('clients.edit'))->name('clients.contacts.edit');
        Route::put('/clients/{customer}/contacts/{contact}', [ClientContactController::class, 'update'])->middleware($clients('clients.edit'))->name('clients.contacts.update');
        Route::delete('/clients/{customer}/contacts/{contact}', [ClientContactController::class, 'destroy'])->middleware($clients('clients.delete'))->name('clients.contacts.destroy');

        // Assets and installed equipment (v3.4.0). Visibility follows the client (ScopesClientAccess).
        Route::get('/clients/{customer}/plants/{plant}/assets/create', [ClientAssetController::class, 'create'])->middleware($clients('assets.create'))->name('clients.assets.create');
        Route::post('/clients/{customer}/plants/{plant}/assets', [ClientAssetController::class, 'store'])->middleware($clients('assets.create'))->name('clients.assets.store');
        Route::get('/clients/{customer}/assets/{asset}', [ClientAssetController::class, 'show'])->middleware($clients('assets.view'))->name('clients.assets.show');
        Route::get('/clients/{customer}/assets/{asset}/edit', [ClientAssetController::class, 'edit'])->middleware($clients('assets.edit'))->name('clients.assets.edit');
        Route::put('/clients/{customer}/assets/{asset}', [ClientAssetController::class, 'update'])->middleware($clients('assets.edit'))->name('clients.assets.update');
        Route::delete('/clients/{customer}/assets/{asset}', [ClientAssetController::class, 'destroy'])->middleware($clients('assets.delete'))->name('clients.assets.destroy');

        Route::get('/clients/{customer}/assets/{asset}/equipment/create', [InstalledEquipmentController::class, 'create'])->middleware($clients('assets.create'))->name('clients.equipment.create');
        Route::post('/clients/{customer}/assets/{asset}/equipment', [InstalledEquipmentController::class, 'store'])->middleware($clients('assets.create'))->name('clients.equipment.store');
        Route::get('/clients/{customer}/equipment/{equipment}', [InstalledEquipmentController::class, 'show'])->middleware($clients('assets.view'))->name('clients.equipment.show');
        Route::get('/clients/{customer}/equipment/{equipment}/edit', [InstalledEquipmentController::class, 'edit'])->middleware($clients('assets.edit'))->name('clients.equipment.edit');
        Route::put('/clients/{customer}/equipment/{equipment}', [InstalledEquipmentController::class, 'update'])->middleware($clients('assets.edit'))->name('clients.equipment.update');
        Route::delete('/clients/{customer}/equipment/{equipment}', [InstalledEquipmentController::class, 'destroy'])->middleware($clients('assets.delete'))->name('clients.equipment.destroy');
        Route::post('/clients/{customer}/equipment/{equipment}/replace', [InstalledEquipmentController::class, 'replace'])->middleware($clients('assets.edit'))->name('clients.equipment.replace');

        Route::get('/clients/{customer}/equipment/{equipment}/services/create', [EquipmentServiceController::class, 'create'])->middleware($clients('assets.service'))->name('clients.services.create');
        Route::post('/clients/{customer}/equipment/{equipment}/services', [EquipmentServiceController::class, 'store'])->middleware($clients('assets.service'))->name('clients.services.store');
        Route::delete('/clients/{customer}/services/{service}', [EquipmentServiceController::class, 'destroy'])->middleware($clients('assets.delete'))->name('clients.services.destroy');

        Route::post('/clients/{customer}/photos', [ClientPhotoController::class, 'store'])->middleware($clients('assets.create'))->name('clients.photos.store');
        Route::get('/clients/{customer}/photos/{photo}/{size}', [ClientPhotoController::class, 'show'])->middleware($clients('assets.view'))
            ->whereIn('size', ['thumb', 'full'])->name('clients.photos.show');
        Route::delete('/clients/{customer}/photos/{photo}', [ClientPhotoController::class, 'destroy'])->middleware($clients('assets.delete'))->name('clients.photos.destroy');

        Route::middleware($clients('asset_settings.manage'))->prefix('settings/assets')->controller(AssetSettingsController::class)->group(function () {
            Route::get('/', 'index')->name('asset_settings.index');
            Route::post('/asset-types', 'storeAssetType')->name('asset_settings.asset_types.store');
            Route::put('/asset-types/{assetType}', 'updateAssetType')->name('asset_settings.asset_types.update');
            Route::delete('/asset-types/{assetType}', 'destroyAssetType')->name('asset_settings.asset_types.destroy');
            Route::post('/equipment-types', 'storeEquipmentType')->name('asset_settings.equipment_types.store');
            Route::get('/equipment-types/{equipmentType}', 'editEquipmentType')->name('asset_settings.equipment_types.edit');
            Route::put('/equipment-types/{equipmentType}', 'updateEquipmentType')->name('asset_settings.equipment_types.update');
            Route::delete('/equipment-types/{equipmentType}', 'destroyEquipmentType')->name('asset_settings.equipment_types.destroy');
            Route::post('/equipment-types/{equipmentType}/fields', 'storeField')->name('asset_settings.fields.store');
            Route::put('/equipment-types/{equipmentType}/fields/{field}', 'updateField')->name('asset_settings.fields.update');
            Route::delete('/equipment-types/{equipmentType}/fields/{field}', 'destroyField')->name('asset_settings.fields.destroy');
        });

        // Oil analysis (v3.5.0). Visibility follows the client (ScopesClientAccess).
        Route::get('/oil', [OilOverviewController::class, 'index'])->middleware($clients('oil.view'))->name('oil.index');
        Route::get('/clients/{customer}/plants/{plant}/oil/new', [OilSampleController::class, 'start'])->middleware($clients('oil.create'))->name('oil.start');
        Route::get('/clients/{customer}/assets/{asset}/sample-points/create', [OilSamplePointController::class, 'create'])->middleware($clients('oil.create'))->name('oil.points.create');
        Route::post('/clients/{customer}/assets/{asset}/sample-points', [OilSamplePointController::class, 'store'])->middleware($clients('oil.create'))->name('oil.points.store');
        Route::get('/clients/{customer}/sample-points/{point}', [OilSamplePointController::class, 'show'])->middleware($clients('oil.view'))->name('oil.points.show');
        Route::get('/clients/{customer}/sample-points/{point}/edit', [OilSamplePointController::class, 'edit'])->middleware($clients('oil.review'))->name('oil.points.edit');
        Route::put('/clients/{customer}/sample-points/{point}', [OilSamplePointController::class, 'update'])->middleware($clients('oil.review'))->name('oil.points.update');
        Route::delete('/clients/{customer}/sample-points/{point}', [OilSamplePointController::class, 'destroy'])->middleware($clients('oil.delete'))->name('oil.points.destroy');

        Route::get('/clients/{customer}/sample-points/{point}/readings/create', [OilSampleController::class, 'create'])->middleware($clients('oil.create'))->name('oil.samples.create');
        Route::post('/clients/{customer}/sample-points/{point}/readings', [OilSampleController::class, 'store'])->middleware($clients('oil.create'))->name('oil.samples.store');
        Route::get('/clients/{customer}/readings/{sample}', [OilSampleController::class, 'show'])->middleware($clients('oil.view'))->name('oil.samples.show');
        Route::get('/clients/{customer}/readings/{sample}/edit', [OilSampleController::class, 'edit'])->middleware($clients('oil.create'))->name('oil.samples.edit');
        Route::put('/clients/{customer}/readings/{sample}', [OilSampleController::class, 'update'])->middleware($clients('oil.create'))->name('oil.samples.update');
        Route::post('/clients/{customer}/readings/{sample}/submit', [OilSampleController::class, 'submit'])->middleware($clients('oil.create'))->name('oil.samples.submit');
        Route::post('/clients/{customer}/readings/{sample}/approve', [OilSampleController::class, 'approve'])->middleware($clients('oil.review'))->name('oil.samples.approve');
        Route::post('/clients/{customer}/readings/{sample}/reopen', [OilSampleController::class, 'reopen'])->middleware($clients('oil.review'))->name('oil.samples.reopen');
        Route::post('/clients/{customer}/readings/{sample}/regenerate', [OilSampleController::class, 'regenerate'])->middleware($clients('oil.review'))->name('oil.samples.regenerate');
        Route::get('/clients/{customer}/readings/{sample}/report', [OilSampleController::class, 'report'])->middleware($clients('oil.view'))->name('oil.samples.report');
        Route::delete('/clients/{customer}/readings/{sample}', [OilSampleController::class, 'destroy'])->middleware($clients('oil.delete'))->name('oil.samples.destroy');

        Route::middleware($clients('oil.settings'))->prefix('settings/oil')->controller(OilSettingsController::class)->group(function () {
            Route::get('/', 'index')->name('oil.settings.index');
            Route::post('/limits', 'storeLimit')->name('oil.settings.limits.store');
            Route::put('/limits/{limit}', 'updateLimit')->name('oil.settings.limits.update');
            Route::delete('/limits/{limit}', 'destroyLimit')->name('oil.settings.limits.destroy');
            Route::post('/applications', 'storeApplication')->name('oil.settings.applications.store');
            Route::put('/applications/{application}', 'updateApplication')->name('oil.settings.applications.update');
            Route::post('/report', 'saveReport')->name('oil.settings.report');
            Route::get('/letterhead', 'letterhead')->name('oil.settings.letterhead');
        });

        Route::get('/settings/contact-roles', [ContactRoleController::class, 'index'])->middleware($clients('contact_roles.manage'))->name('contact_roles.index');
        Route::get('/settings/contact-roles/create', [ContactRoleController::class, 'create'])->middleware($clients('contact_roles.manage'))->name('contact_roles.create');
        Route::post('/settings/contact-roles', [ContactRoleController::class, 'store'])->middleware($clients('contact_roles.manage'))->name('contact_roles.store');
        Route::get('/settings/contact-roles/{contactRole}/edit', [ContactRoleController::class, 'edit'])->middleware($clients('contact_roles.manage'))->name('contact_roles.edit');
        Route::put('/settings/contact-roles/{contactRole}', [ContactRoleController::class, 'update'])->middleware($clients('contact_roles.manage'))->name('contact_roles.update');

        // Links from before v3.3.0 (bookmarks, old e-mails) still work.
        Route::redirect('/customers', '/clients', 301)->name('customers.index');
        Route::get('/customers/{customer}', fn (string $customer) => redirect('/clients/'.rawurlencode($customer), 301))
            ->whereNumber('customer')->name('customers.show');

        Route::get('/employees', [EmployeeController::class, 'index'])
            ->middleware(CheckPermission::class . ':employees.view')
            ->name('employees.index');
        Route::get('/employees/create', [EmployeeController::class, 'create'])
            ->middleware(CheckPermission::class . ':employees.create')
            ->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])
            ->middleware(CheckPermission::class . ':employees.create')
            ->name('employees.store');

        Route::get('/employees/{employee}/documents/create', [EmployeeDocumentController::class, 'create'])
            ->middleware(CheckPermission::class . ':employee_documents.upload')
            ->name('employee_documents.create');
        Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])
            ->middleware(CheckPermission::class . ':employee_documents.upload')
            ->name('employee_documents.store');
        Route::get('/employee-documents/{document}/download', [EmployeeDocumentController::class, 'download'])
            ->middleware(CheckPermission::class . ':employee_documents.view')
            ->name('employee_documents.download');
        Route::patch('/employee-documents/{document}/inactive', [EmployeeDocumentController::class, 'markInactive'])
            ->middleware(CheckPermission::class . ':employee_documents.manage')
            ->name('employee_documents.inactive');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])
            ->middleware(CheckPermission::class . ':employees.view')
            ->name('employees.show');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])
            ->middleware(CheckPermission::class . ':employees.edit')
            ->name('employees.edit');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])
            ->middleware(CheckPermission::class . ':employees.edit')
            ->name('employees.update');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
            ->middleware(CheckPermission::class . ':employees.delete')
            ->name('employees.destroy');

        Route::get('/departments', [DepartmentController::class, 'index'])
            ->middleware(CheckPermission::class . ':departments.view')
            ->name('departments.index');
        Route::get('/departments/create', [DepartmentController::class, 'create'])
            ->middleware(CheckPermission::class . ':departments.create')
            ->name('departments.create');
        Route::post('/departments', [DepartmentController::class, 'store'])
            ->middleware(CheckPermission::class . ':departments.create')
            ->name('departments.store');
        Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])
            ->middleware(CheckPermission::class . ':departments.edit')
            ->name('departments.edit');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])
            ->middleware(CheckPermission::class . ':departments.edit')
            ->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])
            ->middleware(CheckPermission::class . ':departments.delete')
            ->name('departments.destroy');

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware(CheckPermission::class . ':roles.view')
            ->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])
            ->middleware(CheckPermission::class . ':roles.create')
            ->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware(CheckPermission::class . ':roles.create')
            ->name('roles.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])
            ->middleware(CheckPermission::class . ':roles.edit')
            ->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware(CheckPermission::class . ':roles.edit')
            ->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware(CheckPermission::class . ':roles.delete')
            ->name('roles.destroy');
        });
    });
});
