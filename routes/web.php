<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ConductorController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\VehicleRequestController;
use App\Http\Controllers\ForceChangePasswordController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleReturnController;
use App\Http\Controllers\MeetingRoomController;
use App\Http\Controllers\RoomReservationController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\NotificationController;

use App\Http\Controllers\RoutePlanningController;
use App\Http\Controllers\RenditionController;

Route::middleware(['auth', 'force.password.change'])->group(function () {
    // Rutas de Planificación de Ruta
    Route::prefix('planificaciones')->name('route-plannings.')->middleware('module:renditions')->group(function () {
        Route::get('/', [RoutePlanningController::class, 'index'])->name('index');
        Route::get('/crear', [RoutePlanningController::class, 'create'])->name('create');
        Route::post('/', [RoutePlanningController::class, 'store'])->name('store');
        Route::post('/excepciones', [\App\Http\Controllers\PlanningExceptionController::class, 'store'])->name('exceptions.store');
        Route::post('/excepciones/{exception}/resolver', [\App\Http\Controllers\PlanningExceptionController::class, 'decide'])
            ->middleware('role:jefatura')->name('exceptions.decide');
        Route::get('/{planning}/pdf', [RoutePlanningController::class, 'downloadPdf'])->name('pdf');

        // Acciones de Jefatura
        Route::middleware('role:jefatura')->group(function () {
            Route::post('/{planning}/approve-jefatura', [RoutePlanningController::class, 'approveByJefatura'])->name('approve-jefatura');
            Route::post('/{planning}/reject-jefatura', [RoutePlanningController::class, 'rejectByJefatura'])->name('reject-jefatura');
            Route::post('/{planning}/autorizar-alojamiento', [RoutePlanningController::class, 'authorizeLodging'])->name('authorize-lodging');
        });
        
        
        // Acciones de Finanzas
        Route::middleware('role:finances')->group(function () {
            Route::post('/{planning}/approve-finances', [RoutePlanningController::class, 'approveByFinances'])->name('approve-finances');
            Route::post('/{planning}/reject-finances', [RoutePlanningController::class, 'rejectByFinances'])->name('reject-finances');
        });
        Route::post('/{planning}/send-notification', [RoutePlanningController::class, 'sendTravelNotification'])->name('send-notification');
        Route::post('/{planning}/lock', [RoutePlanningController::class, 'lock'])->name('lock');
        Route::post('/{planning}/unlock', [RoutePlanningController::class, 'unlock'])->name('unlock');
    });

    // Rutas de Rendiciones
    Route::prefix('rendiciones')->name('renditions.')->middleware(['module:renditions', \App\Http\Middleware\RenditionMutationTransaction::class])->group(function () {
        Route::get('/', [RenditionController::class, 'index'])->name('index');
        Route::middleware('role:admin,controlling')->group(function () {
            Route::get('/calendario', [\App\Http\Controllers\BusinessCalendarController::class, 'index'])->name('calendar');
            Route::post('/calendario', [\App\Http\Controllers\BusinessCalendarController::class, 'store'])->name('calendar.store');
            Route::delete('/calendario/{holiday}', [\App\Http\Controllers\BusinessCalendarController::class, 'destroy'])->name('calendar.destroy');
            Route::post('/calendario/confirmar', [\App\Http\Controllers\BusinessCalendarController::class, 'confirmYear'])->name('calendar.confirm');
        });
        Route::post('/{rendition}/lock', [RenditionController::class, 'lock'])->name('lock');
        Route::post('/{rendition}/unlock', [RenditionController::class, 'unlock'])->name('unlock');
        Route::get('/rendition-expenses/{expense}/attachment',[RenditionController::class, 'downloadAttachment'])->name('expenses.attachment');
        Route::get('/{rendition}/ver', [RenditionController::class, 'show'])->name('show');
        Route::post('/{rendition}/nuevo-intento', [RenditionController::class, 'newAttempt'])->name('new-attempt');
        Route::post('/{rendition}/gastos', [RenditionController::class, 'storeExpense'])->name('expenses.store');
        Route::put('/{rendition}/gastos/{expense}', [RenditionController::class, 'updateExpense'])->name('expenses.update');
        Route::delete('/{rendition}/gastos/{expense}', [RenditionController::class, 'destroyExpense'])->name('expenses.destroy');
        Route::post('/{rendition}/gastos/{expense}/autorizar-excedente-alojamiento', [RenditionController::class, 'approveLodgingExcess'])->name('expenses.approve-lodging-excess');
        Route::middleware('role:controlling')->group(function () {
            Route::post('/gastos/{expense}/validar', [RenditionController::class, 'validateExpense'])->name('expenses.validate');
            Route::post('/gastos/{expense}/observar', [RenditionController::class, 'invalidateExpense'])->name('expenses.invalidate');
        });
        Route::post('/{rendition}/enviar', [RenditionController::class, 'submitRendition'])->name('submit');
        Route::get('/{rendition}/pdf', [RenditionController::class, 'downloadPdf'])->whereNumber('rendition')->name('pdf');
        
        // Paneles específicos por rol/departamento
        Route::get('/aprobaciones-jefatura', [RenditionController::class, 'approvals'])->middleware('role:jefatura')->name('approvals');
        Route::get('/finanzas', [RenditionController::class, 'finances'])->middleware('role:finances')->name('finances');
        Route::get('/controlling', [RenditionController::class, 'controlling'])->middleware('role:controlling')->name('controlling');
        Route::get('/historial', [RenditionController::class, 'history'])->middleware('role:worker,jefatura,controlling,finances')->name('history');
        Route::get('/reportes', [RenditionController::class, 'reports'])->middleware('role:finances,controlling')->name('reports');
        Route::get('/reportes/exportar', [\App\Http\Controllers\RenditionReportController::class, 'xlsx'])->middleware('role:finances,controlling')->name('reports.export');
        Route::get('/reportes/pdf', [\App\Http\Controllers\RenditionReportController::class, 'pdf'])->middleware('role:finances,controlling')->name('reports.pdf');
        
        // Acciones sobre Rendiciones
        Route::middleware('role:jefatura')->group(function () {
            Route::post('/{rendition}/approve-jefatura', [RenditionController::class, 'approveByJefatura'])->name('approve-jefatura-rendition');
            Route::post('/{rendition}/reject-jefatura', [RenditionController::class, 'rejectByJefatura'])->name('reject-jefatura-rendition');
        });
        Route::middleware('role:finances')->group(function () {
            Route::post('/{rendition}/payment-completed', [RenditionController::class, 'markPaymentCompleted'])->name('payment-completed');
            Route::post('/{rendition}/approve-finances', [RenditionController::class, 'approveByFinances'])->name('approve-finances-rendition');
            Route::post('/{rendition}/reject-finances', [RenditionController::class, 'rejectByFinances'])->name('reject-finances-rendition');
        });
        Route::middleware('role:controlling')->group(function () {
            Route::post('/{rendition}/approve-controlling', [RenditionController::class, 'approveByControlling'])->name('approve-controlling-rendition');
            Route::post('/{rendition}/reject-controlling', [RenditionController::class, 'rejectByControlling'])->name('reject-controlling-rendition');
        });
        Route::post('/{rendition}/upload-transfer-proof', [RenditionController::class, 'uploadTransferProof'])->name('upload-transfer-proof');
        Route::get('/{rendition}/download-transfer-proof', [RenditionController::class, 'downloadTransferProof'])->name('download-transfer-proof');
        Route::post('/{id}/reject-transfer', [RenditionController::class, 'rejectTransferProof'])->middleware('role:finances')->name('reject-transfer');
        Route::post('/unlock-all', [RoutePlanningController::class, 'unlockAll'])->name('unlock-all');
    });
    Route::prefix('centros-de-costo')->name('cost-centers.')->middleware(['module:renditions', 'role:admin,controlling,finances'])->group(function () {
        Route::get('/', [\App\Http\Controllers\CostCenterController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\CostCenterController::class, 'save'])->name('save');
        Route::post('/asignaciones', [\App\Http\Controllers\CostCenterController::class, 'assign'])->name('assign');
    });
});



// Página de inicio
Route::get('/', function () {
    return Auth::check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'force.password.change', 'role:admin,supervisor,driver,worker,viewer,jefatura,controlling,finances'])
    ->name('dashboard');

    // Panel de Vehiculos
Route::get('/vehicles/dashboard', [VehicleController::class, 'index'])
    ->middleware(['auth', 'force.password.change', 'role:admin,supervisor,driver,worker,viewer,jefatura,controlling,finances'])
    ->name('vehicles.dashboard');

    // Gestión de Activos
Route::get('/assets/dashboard', [AssetController::class, 'dashboard'])
    ->middleware(['auth', 'force.password.change', 'role:admin,jefatura'])
    ->name('assets.dashboard');

    // Gestion de Salas
Route::get('/salas/dashboard', [RoomReservationController::class, 'index'])
    ->middleware(['auth', 'force.password.change', 'role:admin,supervisor,worker,driver,viewer,jefatura,controlling,finances'])
    ->name('salas.dashboard');

Route::get('/reservar-sala', function () {
    return redirect()->route('salas.dashboard');
});

// Grupo de rutas para el perfil de usuario
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Rutas de Vehículos (Papelera) - Solo Admin y Supervisor
    Route::middleware(['role:supervisor'])->group(function () {
        Route::get('papelera/vehiculos', [VehicleController::class, 'trash'])->name('vehicles.trash');
        Route::put('papelera/vehiculos/{id}/restore', [VehicleController::class, 'restore'])->name('vehicles.restore');
        Route::delete('papelera/vehiculos/{id}/force-delete', [VehicleController::class, 'forceDelete'])->name('vehicles.force-delete');
        Route::delete('papelera/vehiculos/empty', [VehicleController::class, 'emptyTrash'])->name('vehicles.empty-trash');

        // Recurso de Vehículos
        Route::resource('vehiculos', VehicleController::class)
            ->names([
                'index' => 'vehicles.index',
                'create' => 'vehicles.create',
                'store' => 'vehicles.store',
                'show' => 'vehicles.show',
                'edit' => 'vehicles.edit',
                'update' => 'vehicles.update',
                'destroy' => 'vehicles.destroy',
            ])
            ->parameters(['vehiculos' => 'vehicle'])
            ->except(['show']);

                });

                // Conductores: siguen igual (admin y supervisor) hasta que el PDF lo defina
        Route::middleware(['role:admin,supervisor'])->group(function () {
        // Rutas de Conductores
        Route::get('/conductores/trash', [ConductorController::class, 'trash'])->name('conductores.trash');
        Route::post('/conductores/{id}/restore', [ConductorController::class, 'restore'])->name('conductores.restore');
        Route::delete('/conductores/{id}/force-delete', [ConductorController::class, 'forceDelete'])->name('conductores.force-delete');

        Route::get('/conductores', [ConductorController::class, 'index'])->name('conductores.index');
        Route::get('/conductores/nuevo', [ConductorController::class, 'create'])->name('conductores.create');
        Route::post('/conductores', [ConductorController::class, 'store'])->name('conductores.store');
        Route::get('/conductores/{conductor}/edit', [ConductorController::class, 'edit'])->name('conductores.edit');
        Route::put('/conductores/{conductor}', [ConductorController::class, 'update'])->name('conductores.update');
        Route::delete('/conductores/{conductor}', [ConductorController::class, 'destroy'])->name('conductores.destroy');
    });
 });
    // Gestión de Salas 
    // Gestión de Salas - Catálogo y Disponibilidad (Accesible para todos, incl. Viewer)
    Route::get('/reservar-sala', [RoomReservationController::class, 'index'])->name('reservations.catalog');
    Route::get('/rooms/{room}/availability', [RoomReservationController::class, 'availability'])->name('rooms.availability');
    
    Route::get('/admin/rooms/agenda', [RoomReservationController::class, 'agenda'])
        ->middleware(['role:admin,supervisor,worker,driver,controlling,jefatura,viewer,finances'])
        ->name('rooms.agenda');

    // Acciones de Reserva (Solo Admin, Supervisor, Worker, Driver, Jefatura) - NO Viewer
    Route::middleware(['role:admin,supervisor,worker,driver,jefatura,controlling,finances'])->group(function () {
        Route::post('/reservar-sala', [RoomReservationController::class, 'store'])->name('reservations.store');
        Route::get('/mis-reservas-salas', [RoomReservationController::class, 'myReservations'])->name('reservations.my_reservations');
        Route::put('/mis-reservas-salas/{id}/cancel', [RoomReservationController::class, 'cancel'])->name('reservations.cancel');
    });
    //filtrado solo admin y supervisor
    Route::middleware(['role:admin,supervisor'])->group(function () {

        Route::get('rooms/trash', [MeetingRoomController::class, 'trash'])->name('rooms.trash');
        Route::put('rooms/{id}/restore', [MeetingRoomController::class, 'restore'])->name('rooms.restore');
        Route::delete('rooms/{id}/force-delete', [MeetingRoomController::class, 'forceDelete'])->name('rooms.force-delete');
        Route::resource('rooms', MeetingRoomController::class);

        Route::put('/room-reservations/{id}/approve', [RoomReservationController::class, 'approve'])->name('room-reservations.approve');
        Route::put('/room-reservations/{id}/reject', [RoomReservationController::class, 'reject'])->name('room-reservations.reject');
        Route::put('/room-reservations/{id}/cancel-admin', [RoomReservationController::class, 'cancelByAdmin'])->name('room-reservations.cancel_admin');

        Route::get('/admin/rooms/history', [RoomReservationController::class, 'history'])->name('rooms.history');
        Route::get('/admin/rooms/report', [RoomReservationController::class, 'downloadMonthlyReport'])->name('rooms.report');
        Route::get('/admin/reservar-externo', [RoomReservationController::class, 'createExternal'])->name('reservations.create_external');
        Route::post('/admin/reservar-externo', [RoomReservationController::class, 'storeExternal'])->name('reservations.store_external');
    });

    // Rutas de Mantenimiento
    Route::post('vehiculos/{vehicle}/maintenance/state', [MaintenanceController::class, 'updateState'])->name('vehicles.maintenance.state');
    Route::post('vehiculos/{vehicle}/maintenance/request', [MaintenanceController::class, 'storeRequest'])->name('vehicles.maintenance.request');
    Route::post('vehiculos/{vehicle}/maintenance/complete', [MaintenanceController::class, 'complete'])->name('vehicles.maintenance.complete');
    Route::post('maintenance/requests/{id}/accept', [MaintenanceController::class, 'acceptRequest'])->name('maintenance.requests.accept');
    Route::get('vehiculos/{vehicle}/historial-mantenimiento', [MaintenanceController::class, 'history'])->name('vehicles.maintenance.history');
    Route::get('vehiculos/{vehicle}/historial-mantenimiento/pdf', [MaintenanceController::class, 'downloadHistoryPdf'])->name('vehicles.maintenance.history.pdf');

    // Trigger manual de alertas (Solo para pruebas/demo)
    // Trigger manual de alertas (Solo para pruebas/demo)
    Route::get('/maintenance/check', function (\App\Services\MaintenanceService $service) {
        $service->checkAndNotify();
        return redirect()->back()->with('success', 'Chequeo de alertas ejecutado.');
    })->name('maintenance.check');

    // Rutas de Solicitudes de Vehículos (Reservas)
    Route::get('/solicitar-vehiculo', [VehicleRequestController::class, 'create'])->name('requests.create');
    Route::post('/solicitar-vehiculo', [VehicleRequestController::class, 'store'])->name('requests.store');
    Route::get('/mis-reservas', [VehicleRequestController::class, 'index'])->name('requests.index');
    // Gestión de solicitudes: exclusivo para supervisores
    Route::middleware(['role:supervisor'])->group(function () {
        Route::post('/requests/{id}/approve', [VehicleRequestController::class, 'approve'])->name('requests.approve');
        Route::post('/requests/{id}/reject', [VehicleRequestController::class, 'reject'])->name('requests.reject');
        Route::get('/gestion-solicitudes', [
            VehicleRequestController::class,
            'manage'
        ])->name('requests.manage');

        Route::post('/requests/{id}/cancel-supervisor', [
            VehicleRequestController::class,
            'cancelBySupervisor'
        ])->name('requests.cancel.supervisor');

    });

    Route::post('/requests/{id}/complete', [VehicleRequestController::class, 'complete'])->name('requests.complete');
    Route::post('/requests/{id}/finish-early', [VehicleRequestController::class, 'finishEarly'])->name('requests.finish-early');
    Route::get('/historial-uso-vehiculos', [VehicleRequestController::class, 'history'])->name('requests.history.index');
    Route::get('/historial-uso-vehiculos/papelera', [VehicleRequestController::class, 'trash'])->name('requests.history.trash');
    Route::delete('/historial-uso-vehiculos/{id}', [VehicleRequestController::class, 'destroy'])->name('requests.history.destroy');
    Route::put('/historial-uso-vehiculos/{id}/restore', [VehicleRequestController::class, 'restore'])->name('requests.history.restore');
    Route::delete('/historial-uso-vehiculos/{id}/force', [VehicleRequestController::class, 'forceDelete'])->name('requests.history.force-delete');
    Route::post('/requests/{id}/cancel', [VehicleRequestController::class, 'cancel'])->name('requests.cancel');

    // AJAX Check for External RUT
    Route::get('/requests/check-external-rut', [VehicleRequestController::class, 'checkExternalRut'])->name('requests.check-external-rut');

    // Delivery Photos (Check-in) y Start Trip
    Route::post('/requests/{id}/delivery-photos', [VehicleRequestController::class, 'uploadDeliveryPhotos'])->name('requests.delivery-photos');
    Route::delete('/requests/{id}/delivery-photos', [VehicleRequestController::class, 'deleteDeliveryPhoto'])->name('requests.delete-delivery-photo');
    Route::post('/requests/{id}/start-trip', [VehicleRequestController::class, 'startTrip'])->name('requests.start-trip');


    // Historial de Devoluciones (Admin)
    Route::get('/admin/returns/trash', [VehicleReturnController::class, 'trash'])->name('admin.returns.trash');
    Route::put('/admin/returns/{id}/restore', [VehicleReturnController::class, 'restore'])->name('admin.returns.restore');
    Route::delete('/admin/returns/{id}/force-delete', [VehicleReturnController::class, 'forceDelete'])->name('admin.returns.force-delete');
    Route::delete('/admin/returns/{id}', [VehicleReturnController::class, 'destroy'])->name('admin.returns.destroy');
    Route::get('/admin/returns', [VehicleReturnController::class, 'index'])->name('admin.returns.index');
    Route::get('/fuel-loads', [App\Http\Controllers\FuelLoadController::class, 'index'])->name('fuel-loads.index');
    Route::post('/fuel-loads', [App\Http\Controllers\FuelLoadController::class, 'store'])->name('fuel-loads.store');

    // Notificaciones
    Route::get('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'read'])->name('notifications.read');
    Route::delete('/notifications/{id}', [\App\Http\Controllers\NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroyAll');
    Route::post('/notifications/mark-all', [\App\Http\Controllers\NotificationController::class, 'markAllRead'])->name('notifications.markAll');
    Route::get('/notifications/unread-count', [\App\Http\Controllers\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notifications/latest', [\App\Http\Controllers\NotificationController::class, 'latest'])->name('notifications.latest');

    // Gestión de Activos - Admin y Supervisor
    Route::middleware(['role:admin,supervisor'])->group(function () {
        Route::get('/assets/reports', [\App\Http\Controllers\AssetReportController::class, 'index'])->name('assets.reports.index');
        Route::get('/assets/reports/export', [\App\Http\Controllers\AssetReportController::class, 'export'])->name('assets.reports.export');
        Route::get('/assets/trash', [\App\Http\Controllers\AssetController::class, 'trash'])->name('assets.trash');
        Route::put('/assets/{id}/restore', [\App\Http\Controllers\AssetController::class, 'restore'])->name('assets.restore');
        Route::delete('/assets/{id}/force-delete', [\App\Http\Controllers\AssetController::class, 'forceDelete'])->name('assets.force-delete');
        Route::delete('/assets/trash/empty', [\App\Http\Controllers\AssetController::class, 'emptyTrash'])->name('assets.empty-trash');
        Route::get('/assets/{id}/barcode', [\App\Http\Controllers\AssetController::class, 'downloadBarcode'])->name('assets.barcode');
        Route::post('/assets/barcodes/batch', [\App\Http\Controllers\AssetController::class, 'downloadBarcodes'])->name('assets.barcodes.batch');
        Route::post('/assets/{id}/assign', [\App\Http\Controllers\AssetController::class, 'assign'])->name('assets.assign');
        Route::put('/assets/{id}/cancel-assignment', [\App\Http\Controllers\AssetController::class, 'cancelAssignment'])->name('assets.cancel-assignment');
        Route::put('/assets/{id}/assignment/update', [\App\Http\Controllers\AssetController::class, 'updateAssignment'])->name('assets.update-assignment');
        Route::get('/assets/{id}/history', [\App\Http\Controllers\AssetController::class, 'history'])->name('assets.history');
        Route::get('/assets/{id}/history/pdf', [\App\Http\Controllers\AssetController::class, 'downloadHistoryPdf'])->name('assets.history.pdf');
        Route::get('/assets/export-pdf', [\App\Http\Controllers\AssetController::class, 'exportPdf'])->name('assets.export-pdf');
        Route::resource('asset-categories', \App\Http\Controllers\AssetCategoryController::class)
           ->except(['show', 'create', 'edit']);

        // Rutas para resolver alertas de daños y mantenciones
        Route::post('/assets/{id}/maintenance', [\App\Http\Controllers\AssetController::class, 'sendToMaintenance'])->name('assets.maintenance.send');
        Route::post('/assets/{id}/maintenance/finish', [\App\Http\Controllers\AssetController::class, 'finishMaintenance'])->name('assets.maintenance.finish');
        Route::post('/assets/{id}/write-off', [\App\Http\Controllers\AssetController::class, 'writeOff'])->name('assets.write-off');

        Route::resource('assets', \App\Http\Controllers\AssetController::class)
            ->except(['show']);

        // Trabajadores Externos
        Route::get('/workers/check-rut', [\App\Http\Controllers\WorkerController::class, 'checkRut'])->name('workers.check-rut');
        Route::get('/workers/trash', [\App\Http\Controllers\WorkerController::class, 'trash'])->name('workers.trash');
        Route::post('/workers/{id}/restore', [\App\Http\Controllers\WorkerController::class, 'restore'])->name('workers.restore');
        Route::delete('/workers/{id}/force-delete', [\App\Http\Controllers\WorkerController::class, 'forceDelete'])->name('workers.force-delete');
        Route::resource('workers', \App\Http\Controllers\WorkerController::class);

        // Personas Externas Frecuentes
        Route::get('/external-people/trash', [\App\Http\Controllers\FrequentExternalPersonController::class, 'trash'])->name('external-people.trash');
        Route::post('/external-people/{id}/restore', [\App\Http\Controllers\FrequentExternalPersonController::class, 'restore'])->name('external-people.restore');
        Route::delete('/external-people/{id}/force-delete', [\App\Http\Controllers\FrequentExternalPersonController::class, 'forceDelete'])->name('external-people.force-delete');
        Route::delete('/external-people/empty-trash', [\App\Http\Controllers\FrequentExternalPersonController::class, 'emptyTrash'])->name('external-people.empty-trash');
        Route::resource('external-people', \App\Http\Controllers\FrequentExternalPersonController::class);
    });



// Rutas de cambio de contraseña forzado 
Route::middleware(['auth'])->group(function () {
    Route::get('/change-password', [ForceChangePasswordController::class, 'show'])
        ->name('password.change.notice');
    Route::post('/change-password', [ForceChangePasswordController::class, 'update'])
        ->name('password.change.update');
});

//
Route::middleware(['auth', 'force.password.change'])->group(function () {
    //gestion de usuarios - Solo Admin
    Route::middleware(['role:admin'])->group(function () {
        Route::put('users/{id}/restore', [UserController::class, 'restore'])->name('users.restore');
        Route::delete('users/{id}/force-delete', [UserController::class, 'forceDelete'])->name('users.force-delete');
        Route::resource('users', UserController::class);
    });


    Route::get('/assets/users-history', [\App\Http\Controllers\AssetController::class, 'usersHistoryIndex'])
        ->name('assets.users-history-index');

    Route::get('/assets/users/{id}/history', [\App\Http\Controllers\AssetController::class, 'userAssetHistory'])
        ->name('users.asset-history');

    Route::get('/assets/workers/{id}/history', [\App\Http\Controllers\AssetController::class, 'workerAssetHistory'])
        ->name('workers.asset-history');
    Route::get('/assets/user-history/{id}/pdf', [\App\Http\Controllers\AssetController::class, 'downloadUserHistoryPdf'])->name('users.asset-history.pdf');

    Route::get('/vehiculos/usuarios-historial', [VehicleController::class, 'usersHistoryIndex'])->name('vehicles.users-history-index');
    Route::get('/vehiculos/usuarios/{id}/historial', [VehicleController::class, 'userUsageHistory'])->name('vehicles.user-usage-history');
    Route::get('/vehiculos/conductores/{id}/historial', [VehicleController::class, 'workerUsageHistory'])->name('vehicles.worker-usage-history');
    Route::get('/vehiculos/usuarios/{id}/pdf', [VehicleController::class, 'downloadUserHistoryPdf'])->name('vehicles.user-history.pdf');

});

require __DIR__ . '/auth.php';
