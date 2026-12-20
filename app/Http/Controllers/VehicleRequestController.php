<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Log;
use Exception;
use App\Models\Vehicle;
use App\Models\VehicleRequest;
use App\Models\VehicleReturn;
use App\Models\VehicleMaintenanceState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use App\Models\User;
use App\Notifications\NewVehicleRequestNotification;
use App\Notifications\VehicleReturnedNotification;
use App\Notifications\VehicleRequestCancelledNotification;

class VehicleRequestController extends Controller
{
    /**
     * Muestra las reservas del usuario actual.
     */
    public function index(Request $request)
    {
        $query = VehicleRequest::with([
            'vehicle' => function ($query) {
                $query->withTrashed();
            }
        ])->where('user_id', Auth::id());

        // Filtro por pestaña (estado)
        $tab = $request->get('tab', 'all');
        if ($tab !== 'all') {
            $query->where('status', $tab);
        }

        // Filtro por búsqueda (vehículo)
        if ($search = $request->get('search')) {
            $query->whereHas('vehicle', function ($q) use ($search) {
                $q->where('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('plate', 'like', "%{$search}%");
            });
        }

        // Filtro por rango de fechas
        if ($startDate = $request->get('start_date')) {
            $query->whereDate('start_date', '>=', $startDate);
        }
        if ($endDate = $request->get('end_date')) {
            $query->whereDate('end_date', '<=', $endDate);
        }

        $requests = $query->orderBy('created_at', 'desc')->get();

        return view('requests.index', compact('requests'));
    }

    /**
     * Muestra el formulario para solicitar un vehículo.
     */
    public function create()
    {
        $user = Auth::user();

        // Verificar si el usuario tiene licencia vigente.
        $userHasValidLicense = $user->license_expires_at 
            && $user->license_expires_at >= now()->startOfDay();
            $vehicles = Vehicle::whereNotIn('status', ['maintenance', 'out_of_service'])
            ->when($user->role !== 'supervisor', fn ($q) => $q->where('is_public', true))
            ->get();

        $conductors = in_array($user->role, ['admin', 'supervisor', 'worker','controlling', 'finances'])
            ? \App\Models\Conductor::whereDate('fecha_licencia', '>=', now()->startOfDay())
                ->orderBy('nombre')
                ->get()
            : collect([]);

        // Obtener usuarios disponibles para acompañantes.
        $users = \App\Models\User::where('is_active', true)
            ->orderBy('name')
            ->get();

        // Obtener personas externas frecuentes para acompañantes
        $frequentExternalPersons = \App\Models\FrequentExternalPerson::orderBy('name')->get();

        return view('requests.create', compact(
            'vehicles',
            'conductors',
            'users',
            'frequentExternalPersons',
            'userHasValidLicense'
        ));
    }
    /**
    * Consulta disponibilidad visual de vehículos según rango de fechas y Buscar reservas que generen conflicto para mostrar estado (Disponible, Reservado, En viaje).
     * Se utiliza en el formulario de creación de solicitud para mostrar disponibilidad en tiempo real.
     * Retorna JSON con estado de cada vehículo.
    */
    public function availability(Request $request)
{
    $request->validate([
        'start_date' => 'required|date',
        'end_date' => 'required|date|after:start_date',
    ]);

    $vehicles = Vehicle::whereNotIn('status', ['maintenance', 'out_of_service'])
        ->when(Auth::user()->role !== 'supervisor', fn ($q) => $q->where('is_public', true))
        ->get()
        ->map(function ($vehicle) use ($request) {

            $conflict = VehicleRequest::where('vehicle_id', $vehicle->id)
                ->whereIn('status', ['approved', 'in_trip'])
                ->where(function ($query) use ($request) {
                    $query->where('start_date', '<', $request->end_date)
                          ->where('end_date', '>', $request->start_date);
                })
                ->first();

            return [
                'id' => $vehicle->id,
                'available' => !$conflict,
                'status_label' => !$conflict
                    ? 'Disponible'
                    : ($conflict->status === 'in_trip' ? 'En viaje' : 'Reservado'),
            ];
        });

    return response()->json($vehicles);
}

    /**
     * Almacena una nueva solicitud de reserva.
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        // Si el usuario no tiene licencia vigente, debe asignar un conductor existente.
        $userHasValidLicense = $user->license_expires_at 
            && $user->license_expires_at >= now()->startOfDay();

        if (!$userHasValidLicense && !$request->filled('conductor_id')) {
            return back()->withErrors([
                'conductor_id' => 'No tiene licencia vigente. Debe registrar su licencia en el perfil o seleccionar un conductor existente.'
            ])->withInput();
        }

        $request->validate([
            'vehicle_id' => 'required|exists:vehicles,id',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after:start_date',
            'destination_type' => 'required|in:local,outside',
            'origin' => 'required|string|max:255',
            'destination' => 'required|string|max:255',
            'companions' => 'nullable|array|max:5',
            'companions.*.user_id' => 'nullable|exists:users,id',
            'companions.*.external_name' => 'nullable|string|max:255',
            'companions.*.external_rut' => 'nullable|string|max:20',
            'new_conductor_license_date' => 'nullable|date|after_or_equal:today|required_if:save_conductor_permanently,1',
        ]);

        $vehicle = Vehicle::findOrFail($request->vehicle_id);

if (!$vehicle->is_public && $user->role !== 'supervisor') {
    abort(403, 'No tiene autorización para solicitar este vehículo.');
}

if (!$vehicle->isAvailable($request->start_date, $request->end_date)) {
    return back()->withErrors([
        'vehicle_id' => 'El vehículo ya está reservado en el rango de fechas seleccionado.'
    ])->withInput();
}

        // Crear la solicitud y sus datos relacionados.
        try {
            $vehicleRequest = VehicleRequest::create([
                'user_id' => Auth::id(),
                'vehicle_id' => $vehicle->id,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'status' => 'pending',
                'destination_type' => $request->destination_type,
                'origin' => $request->origin,
                'destination' => $request->destination,
                'conductor_id' => (in_array($user->role, ['admin', 'supervisor','worker']) && $request->has('is_third_party') && $request->conductor_id) ? $request->conductor_id : null,
            ]);

            // Manejo de nuevo conductor si se solicita
            if (in_array($user->role, ['admin', 'supervisor', 'worker','controlling', 'finances']) && $request->has('is_third_party') && !$request->conductor_id && $request->input('new_conductor_name')) {

                // Verificar si se debe guardar permanentemente
                if ($request->has('save_conductor_permanently') && $request->save_conductor_permanently) {
                    // Guardar en tabla de conductores permanentemente
                    $conductor = \App\Models\Conductor::create([
                        'nombre' => $request->input('new_conductor_name'),
                        'rut' => $request->input('new_conductor_rut'), // Puede ser nulo
                        'cargo' => 'Externo', // Valor por defecto
                        'departamento' => 'Externo',
                        'fecha_licencia' => $request->input('new_conductor_license_date'), 
                    ]);

                    $vehicleRequest->update(['conductor_id' => $conductor->id]);
                } else {
                    // Guardar solo para este viaje (temporal)
                    $vehicleRequest->update([
                        'temporary_conductor_name' => $request->input('new_conductor_name'),
                        'temporary_conductor_rut' => $request->input('new_conductor_rut'),
                    ]);
                }
            }

            // Guardar acompañantes si existen
            if ($request->has('companions') && is_array($request->companions)) {
                foreach ($request->companions as $companionData) {
                    // Validar que tenga al menos un user_id o un external_name
                    if (!empty($companionData['user_id']) || !empty($companionData['external_name'])) {
                        \App\Models\VehicleRequestCompanion::create([
                            'vehicle_request_id' => $vehicleRequest->id,
                            'user_id' => $companionData['user_id'] ?? null,
                            'external_name' => $companionData['external_name'] ?? null,
                            'external_rut' => $companionData['external_rut'] ?? null,
                            'external_position' => $companionData['external_position'] ?? null,
                            'external_department' => $companionData['external_department'] ?? null,
                        ]);

                        // Si es persona externa y se marcó "guardar como frecuente"
                        if (
                            !empty($companionData['external_name']) &&
                            isset($companionData['save_as_frequent']) &&
                            $companionData['save_as_frequent']
                        ) {

                            // Verificar que no exista ya con ese nombre
                            $existingPerson = \App\Models\FrequentExternalPerson::where('name', $companionData['external_name'])->first();

                            if (!$existingPerson) {
                                \App\Models\FrequentExternalPerson::create([
                                    'name' => $companionData['external_name'],
                                    'rut' => $companionData['external_rut'] ?? null,
                                ]);
                            }
                        }
                    }
                }
            }

            // Notificar a supervisores
            $recipients = User::where('is_active', 1)
                ->where('role','supervisor')
                ->where(function($q){
                    $q->whereJsonContains('authorized_modules', 'vehicles')
                        ->orWhereJsonContains('authorized_modules', 'all');
                })
                ->get();
            try {
                if ($recipients->count() > 0) {
                    Notification::send($recipients, new NewVehicleRequestNotification($vehicleRequest));
                }
            } catch (Exception $e) {
                Log::error('Error al enviar notificación de solicitud de vehículo', [
                    'vehicle_request_id' => $vehicleRequest->id,
                    'error' => $e->getMessage(),
                ]);
                // Continuar sin interrumpir el proceso principal
            }
            return redirect()->route('requests.index')->with('success', 'Solicitud enviada correctamente. Esperando aprobación.');
    
            } catch (Exception $e) {
                Log::error('Error al crear solicitud de vehículo', [
                    'user_id' => \Auth::id(),
                    'vehicle_id' => $request->vehicle_id,
                    'error' => $e->getMessage(),
                ]);
                return back()->with('error', 'Ocurrió un error al procesar su solicitud. Por favor intente nuevamente.')->withInput();
            }
        }

    /**
     * Aprueba una solicitud de reserva (Admin).
     */
    public function approve($id)
    {
        if (auth()->user()->role !== 'supervisor') {
            abort(403, 'No autorizado para aprobar esta solicitud.');
        }

        $request = VehicleRequest::findOrFail($id);

        // actualizado para validar que solo se puedan aprobar solicitudes pendientes, evitando conflictos de estado
        if ($request->status !== 'pending') {
        return back()->with('error', 'Esta solicitud ya fue procesada.');
        }
        
         if (!$request->vehicle->isAvailable($request->start_date, $request->end_date)) {
        return back()->with('error', 'No se puede aprobar: Existe conflicto de fechas con otra reserva aprobada.');
        }

        $request->update([
            'status' => 'approved']);
        // El vehiculo solo deberia de verse cuando esta ocupado, solo cuando la fecha actual esta dentro del rango de la reserva o
        // o cuando la solicitud esta en estado in_trip.
       

        // Notificar usuario
        $request->user->notify(new \App\Notifications\VehicleRequestStatusNotification($request, 'approved'));

        return back()->with('success', 'Reserva aprobada exitosamente.');
    }

    /**
     * Rechaza una solicitud de reserva (Admin).
     */
    public function reject(Request $req, $id)
    {   
        if (auth()->user()->role !== 'supervisor') {
            abort(403, 'No autorizado para rechazar esta solicitud.');
        }

        try{
            $request = VehicleRequest::findOrFail($id);
            
            if ($request->status !== 'pending') {
            return back()->with('error', 'Esta solicitud ya fue procesada.');

            }

            $reason = $req->input('rejection_reason');

            $request->update([
                'status' => 'rejected',
                'rejection_reason' => $reason
            ]);

            $request->user->notify(
                new \App\Notifications\VehicleRequestStatusNotification($request, 'rejected', $reason)
            );
            return back()->with('success', 'Reserva rechazada.');

        } catch (Exception $e) {
            Log::error('Error al rechazar solicitud de vehículo', [
                'user_id' => \Auth::id(),
                'vehicle_request_id' => $id,
                'error' => $e->getMessage(),
            ]);
            return back()->with('error', 'Ocurrió un error al procesar su solicitud. Por favor intente nuevamente.')->withInput();
        }
    }

    /**
     * Finaliza una reserva (Devolución del vehículo) con checklist detallado.
     */
    public function complete(Request $request, $id)
    {
        $vehicleRequest = VehicleRequest::with('vehicle')->where('user_id', Auth::id())->findOrFail($id);

        // Limpiar formato de kilometraje (eliminar puntos)
        if ($request->has('return_mileage')) {
            $request->merge([
                'return_mileage' => (int) str_replace('.', '', $request->return_mileage)
            ]);
        }

        $request->validate([
            'return_mileage' => [
                'required',
                'integer',
                'min:' . $vehicleRequest->vehicle->mileage,
            ],
            'fuel_level' => 'required|in:1/4,1/2,3/4,casi_lleno,lleno,full',
            'tire_status_front' => 'required|in:good,fair,poor',
            'tire_status_rear' => 'required|in:good,fair,poor',
            'cleanliness' => 'required|in:clean,dirty,very_dirty',
            'body_damage_reported' => 'nullable|boolean',
            'photos' => 'nullable|array|max:5',
            'photos.*' => 'image|max:10240', // Max 10MB per photo
            'comments' => 'nullable|string|max:1000',
        ], [

            'return_mileage.min' => 'El kilometraje de devolución debe ser mayor al kilometraje actual del vehículo (' . number_format($vehicleRequest->vehicle->mileage, 0, ',', '.') . ' KM).',
        ]);

        // Procesar fotos si existen
        $photoPaths = [];
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                // Generar nombre unico: return_{reqId}_{timestamp}_{uniqid}.jpg
                $filename = 'return_' . $vehicleRequest->id . '_' . time() . '_' . uniqid() . '.' . $photo->getClientOriginalExtension();
                $path = $photo->storeAs('returns', $filename, 'public');
                $photoPaths[] = $path;
            }
        }

        // Crear registro de devolución
        // TrY catch para manejo de errores
        try {

            VehicleReturn::create([
                'vehicle_request_id' => $vehicleRequest->id,
                'return_mileage' => $request->return_mileage,
                'fuel_level' => $request->fuel_level,
                'tire_status_front' => $request->tire_status_front,
                'tire_status_rear' => $request->tire_status_rear,
                'cleanliness' => $request->cleanliness,
                'body_damage_reported' => $request->has('body_damage_reported'),
                'comments' => $request->comments,
                'photos_paths' => $photoPaths, // Casted to array in model
            ]);

            // Actualizar vehículo
            $vehicleRequest->vehicle->update([
                'mileage' => $request->return_mileage,
                'status' => 'available'
            ]);

            // Actualizar estado de mantenimiento del vehículo (Neumáticos)
            // Buscamos o creamos el estado de mantenimiento
            $maintenanceState = VehicleMaintenanceState::firstOrCreate(
                ['vehicle_id' => $vehicleRequest->vehicle_id]
            );

            $maintenanceState->update([
                'tire_status_front' => $request->tire_status_front,
                'tire_status_rear' => $request->tire_status_rear,
            ]);

            // Finalizar solicitud
            $vehicleRequest->update([
                'status' => 'completed',
                'return_mileage' => $request->return_mileage
            ]);

            // Detectar si hubo daños reportados
            $hasDamage = $request->has('body_damage_reported') && $request->body_damage_reported;

            try {
                // Notificar a Usuarios 
                $vehicleRequest->user->notify(
                    new VehicleReturnedNotification($vehicleRequest)
                );
                //Notificar a Supervisores autorizados
                $supervisors = User::where('is_active', 1)
                    ->where('role','supervisor')
                    ->where(function($q){
                        $q->whereJsonContains('authorized_modules', 'vehicles')
                            ->orWhereJsonContains('authorized_modules', 'all');

                    })
                    ->get();
                Notification::send(
                    $supervisors, 
                    new VehicleReturnedNotification($vehicleRequest));

            } catch (Exception $e) {
                Log::error('Error al enviar notificaciones de devolución de vehículo', [
                    'user_id' => Auth::id(),
                    'vehicle_request_id' => $vehicleRequest->id,
                    'error' => $e->getMessage(),
                ]);
                 // Continuar sin interrumpir el proceso principal
                 // Se podría agregar un mensaje flash para informar que hubo un error con las notificaciones, pero la devolución se completó
            }
            return back()->with('success', 'Devolución completada, Historial actualizado')->withInput();
        
            } catch (Exception $e) {
                \Log::error('Error al completar devolución de vehículo', [
                    'user_id' => Auth::id(),
                    'vehicle_request_id' => $vehicleRequest->id,
                    'error' => $e->getMessage(),
                ]);
                return back()
                ->with('error', 'No se pudo completar la devolución. Verifique combustible, kilometraje y datos requeridos.')
                ->withInput($request->all());
            }
            

    }

    /**
     * Termina una asignación anticipadamente (sin necesariamente devolución completa todavía, o asumiendo liberación inmediata).
     * Según requerimiento: "terminar la asignación... poner la razon... mostrarse en historial".
     * Esto libera el vehículo y completa la solicitud.
     */
    public function finishEarly(Request $request, $id)
    {
        $vehicleRequest = VehicleRequest::with('vehicle')->findOrFail($id);

        // Validar que sea el usuario correcto o admin (asumimos lógica similar a complete o approve)
        // Por seguridad, si no es admin, debería ser el dueño de la request
        if (Auth::user()->role !== 'supervisor' && $vehicleRequest->user_id !== Auth::id()) {
            abort(403, 'No autorizado para finalizar esta asignación.');
        }

        $now = now();
        $rules = [];

        // Si termina antes de tiempo, la razón es obligatoria
        if ($now < $vehicleRequest->end_date) {
            $rules['early_termination_reason'] = 'required|string|max:255';
        }

        $request->validate($rules);

        // Actualizar datos
        $updateData = [
            'status' => 'completed',
            'original_end_date' => $vehicleRequest->end_date, // Guardar fecha original
            'end_date' => $now, // Cortar fecha a ahora
        ];

        if ($request->has('early_termination_reason')) {
            $updateData['early_termination_reason'] = $request->early_termination_reason;
        }

        $updateData['completed_by_user_id'] = Auth::id();

        $vehicleRequest->update($updateData);

        // Crear registro de devolución (Entrega) automáticamente
        // Usamos valores por defecto ya que es un término rápido sin formulario de inspección
        VehicleReturn::create([
            'vehicle_request_id' => $vehicleRequest->id,
            'return_mileage' => $vehicleRequest->vehicle->mileage, // Asumimos kilometraje actual del vehículo
            'fuel_level' => 'full', // Valor por defecto
            'tire_status_front' => 'good', // Valor por defecto
            'tire_status_rear' => 'good', // Valor por defecto
            'cleanliness' => 'clean', // Valor por defecto
            'body_damage_reported' => false,
            'comments' => 'Término Anticipado: ' . ($request->early_termination_reason ?? 'Sin motivo especificado'),
        ]);

        // Liberar vehículo
        $vehicleRequest->vehicle->update(['status' => 'available']);

        // Notificar a Usuarios y Supervisores autorizados
        $vehicleRequest->user->notify(new VehicleReturnedNotification($vehicleRequest, false)
        );

        $supervisors = User::where('is_active', 1)
            ->where('role','supervisor')
            ->where(function($q){
                $q->whereJsonContains('authorized_modules', 'vehicles')
                    ->orWhereJsonContains('authorized_modules', 'all');
            })
            ->get();
        Notification::send($supervisors, new VehicleReturnedNotification($vehicleRequest, false));

        // Notificar al usuario afectado sobre el término anticipado
        $vehicleRequest->user->notify(new \App\Notifications\VehicleEarlyTerminationNotification($vehicleRequest));

        return back()->with('success', 'Asignación finalizada anticipadamente y devolución registrada.');
    }

    /**FUNCION PARA CANCELAR SOLICITUDES */
    public function cancel($id)
    {
    try {
        $vehicleRequest = VehicleRequest::where('user_id', Auth::id())
            ->findOrFail($id);

        if (!in_array($vehicleRequest->status, ['pending', 'approved'])) {
            return back()->with('error', 'Esta solicitud ya no puede ser cancelada.');
        }

        $vehicleRequest->update([
            'status' => 'cancelled',
        ]);
        // Notificar supervisores autorizados
        $supervisors = User::where('is_active', 1)
            ->where('role', 'supervisor')
            ->where(function ($q) {
                $q->whereJsonContains('authorized_modules', 'vehicles')
                ->orWhereJsonContains('authorized_modules', 'all');
            })
            ->get();

        Notification::send(
            $supervisors,
            new VehicleRequestCancelledNotification($vehicleRequest)
        );

        $vehicleRequest->user->notify(
            new \App\Notifications\VehicleRequestStatusNotification($vehicleRequest, 'cancelled', 'Su solicitud ha sido cancelada exitosamente.')
        );

        return back()->with('success', 'Solicitud cancelada correctamente.');

    } catch (Exception $e) {
        Log::error('Error al cancelar solicitud de vehículo', [
            'user_id' => Auth::id(),
            'vehicle_request_id' => $id,
            'error' => $e->getMessage(),
        ]);

        return back()->with('error', 'No se pudo cancelar la solicitud. Intente nuevamente.');
    }
    }

    public function manage(Request $request)
    { 
        $query = VehicleRequest::with(['user', 'vehicle' => function ($query) {
            $query->withTrashed();
        }])->orderBy('created_at', 'desc');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $requests = $query->paginate(15)->withQueryString();

        return view('requests.manage', compact('requests'));
    }

    public function cancelBySupervisor(Request $request, $id)
    {
        try {
            $request->validate([
                'cancellation_reason' => 'required|string|max:255',
            ], [
                'cancellation_reason.required' => 'Debe ingresar un motivo para cancelar la solicitud.',
            ]);

            $vehicleRequest = VehicleRequest::with(['user', 'vehicle'])->findOrFail($id);

            if (!in_array($vehicleRequest->status, ['pending', 'approved'])) {
                return back()->with('error', 'Esta solicitud ya no puede ser cancelada.');
            }

            $reason = $request->cancellation_reason;

            $vehicleRequest->update([
                'status' => 'cancelled',
                'rejection_reason' => $reason,
            ]);

            $vehicleRequest->user->notify(
                new \App\Notifications\VehicleRequestStatusNotification(
                    $vehicleRequest,
                    'cancelled',
                    $reason
                )
            );

            return back()->with('success', 'Solicitud cancelada correctamente y usuario notificado.');

        } catch (Exception $e) {
            Log::error('Error al cancelar solicitud desde supervisor', [
                'supervisor_id' => Auth::id(),
                'vehicle_request_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'No se pudo cancelar la solicitud.');
        }
    }   


    /**
     * Muestra el historial de uso de vehículos con filtros.
     */
    public function history(Request $request)
    {
        $query = VehicleRequest::with(['user', 'vehicle', 'conductor', 'vehicleReturn'])
            ->whereIn('status', ['completed', 'approved', 'in_trip']) // Solo completadas y en uso, y ahora muestra los vehiculos en viaje 
            ->orderBy('start_date', 'desc');

        // Filtro por rango de fechas (día, mes, año)
        if ($request->filled('filter_type') && $request->filled('filter_value')) {
            $filterType = $request->filter_type;
            $filterValue = $request->filter_value;

            if ($filterType === 'day') {
                $query->whereDate('start_date', $filterValue);
            } elseif ($filterType === 'month') {
                $query->whereYear('start_date', substr($filterValue, 0, 4))
                    ->whereMonth('start_date', substr($filterValue, 5, 2));
            } elseif ($filterType === 'year') {
                $query->whereYear('start_date', $filterValue);
            }
        }

        // Filtro por cargo
        if ($request->filled('cargo')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('cargo', $request->cargo);
            });
        }

        // Búsqueda por nombre de empleado (exacta)
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->whereHas('user', function ($q) use ($searchTerm) {
                $q->where('name', $searchTerm);
            });
        }

        $requests = $query->paginate(15)->withQueryString();

        // Obtener lista única de cargos para el filtro
        $cargos = User::whereNotNull('cargo')
            ->distinct()
            ->pluck('cargo')
            ->sort()
            ->values();

        return view('requests.history', compact('requests', 'cargos'));
    }

    /**
     * Vista de papelera
     */
    public function trash(Request $request)
    {
        $query = VehicleRequest::onlyTrashed()
            ->with(['user', 'vehicle', 'conductor', 'vehicleReturn'])
            ->whereIn('status', ['completed', 'approved'])
            ->orderBy('deleted_at', 'desc');

        // Aplicar mismos filtros que en history
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->whereHas('user', function ($q) use ($searchTerm) {
                $q->where('name', $searchTerm);
            });
        }

        if ($request->filled('filter_type') && $request->filled('filter_value')) {
            $filterType = $request->filter_type;
            $filterValue = $request->filter_value;

            if ($filterType === 'day') {
                $query->whereDate('start_date', $filterValue);
            } elseif ($filterType === 'month') {
                $query->whereYear('start_date', substr($filterValue, 0, 4))
                    ->whereMonth('start_date', substr($filterValue, 5, 2));
            } elseif ($filterType === 'year') {
                $query->whereYear('start_date', $filterValue);
            }
        }

        if ($request->filled('cargo')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('cargo', $request->cargo);
            });
        }

        $requests = $query->paginate(15)->withQueryString();

        $cargos = User::whereNotNull('cargo')
            ->distinct()
            ->pluck('cargo')
            ->sort()
            ->values();

        return view('requests.trash', compact('requests', 'cargos'));
    }

    /**
     * Soft delete - mover a papelera
     */
    public function destroy($id)
    {
        $request = VehicleRequest::findOrFail($id);
        $request->delete();

        return redirect()->route('requests.history.index')
            ->with('success', 'Solicitud movida a la papelera.');
    }

    /**
     * Restaurar desde papelera
     */
    public function restore($id)
    {
        $request = VehicleRequest::withTrashed()->findOrFail($id);
        $request->restore();

        return redirect()->route('requests.history.trash')
            ->with('success', 'Solicitud restaurada exitosamente.');
    }

    /**
     * Eliminar permanentemente
     */
    public function forceDelete($id)
    {
        $request = VehicleRequest::withTrashed()->findOrFail($id);
        $request->forceDelete();

        return redirect()->route('requests.history.trash')
            ->with('success', 'Solicitud eliminada permanentemente.');
    }
    /**
     * Check if an external companion's RUT already exists in the system.
     */
    public function checkExternalRut(Request $request)
    {
        $rut = $request->query('rut');

        if (!$rut) {
            return response()->json(['exists' => false]);
        }

        // 1. Check in Users (Internal)
        $user = User::where('rut', $rut)->first();
        if ($user) {
            return response()->json([
                'exists' => true,
                'type' => 'user',
                'bg_class' => 'bg-blue-100 text-blue-800 border-blue-200',
                'message' => "El RUT {$rut} pertenece al usuario interno: {$user->name} {$user->last_name}. Por favor selecciónelo como 'Usuario Interno'."
            ]);
        }

        // 2. Check in Frequent External People
        $frequent = \App\Models\FrequentExternalPerson::where('rut', $rut)->first();
        if ($frequent) {
            return response()->json([
                'exists' => true,
                'type' => 'external',
                'bg_class' => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                'message' => "El RUT {$rut} ya está registrado como persona frecuente: {$frequent->name}. Por favor selecciónelo de la lista 'Persona Frecuente' o guarde sin marcar 'Guardar como frecuente'."
            ]);
        }

        return response()->json(['exists' => false]);
    }

    /**
     * Sube fotos de recepción del vehículo (Check-in).
     */
    /**
     * Sube fotos de recepción del vehículo (Check-in) y actualiza el comentario de entrega.
     */
    public function uploadDeliveryPhotos(Request $request, $id)
    {
        $vehicleRequest = VehicleRequest::where('user_id', Auth::id())->findOrFail($id);

        if ($vehicleRequest->status !== 'approved') {
            return back()->with('error', 'Solo se pueden subir fotos cuando la solicitud está aprobada y no ha iniciado el viaje.');
        }

        $request->validate([
            'delivery_photos.*' => 'nullable|image|max:10240', // Max 10MB per image, nullable to allow comment update only
            'delivery_comment' => 'nullable|string|max:1000',
        ]);

        $photos = $vehicleRequest->delivery_photos ?? [];

        if ($request->hasFile('delivery_photos')) {
            foreach ($request->file('delivery_photos') as $photo) {
                $path = $photo->store('vehicle_delivery_photos', 'public');
                $photos[] = $path;
            }
        }

        $vehicleRequest->delivery_photos = $photos;

        // Update delivery comment if present (or empty string to clear if needed, relying on nullable)
        if ($request->has('delivery_comment')) {
            $vehicleRequest->delivery_comment = $request->input('delivery_comment');
        }

        $vehicleRequest->save();

        return back()->with('success', 'Información de recepción actualizada correctamente.');
    }

    /**
     * Elimina una foto de recepción específica via AJAX.
     */
    public function deleteDeliveryPhoto(Request $request, $id)
    {
        $vehicleRequest = VehicleRequest::where('user_id', Auth::id())->findOrFail($id);

        if ($vehicleRequest->status !== 'approved') {
            return response()->json(['error' => 'No se pueden eliminar fotos en el estado actual.'], 403);
        }

        $photoPath = $request->input('photo_path');

        if (!$photoPath) {
            return response()->json(['error' => 'Ruta de foto no proporcionada.'], 400);
        }

        $photos = $vehicleRequest->delivery_photos ?? [];
        $updatedPhotos = [];
        $found = false;

        foreach ($photos as $photo) {
            if ($photo === $photoPath) {
                // Encontrada, no la agregamos al nuevo array y la borramos del storage
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($photo)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($photo);
                }
                $found = true;
            } else {
                $updatedPhotos[] = $photo;
            }
        }

        if ($found) {
            // Re-index array keys just in case
            $vehicleRequest->delivery_photos = array_values($updatedPhotos);
            $vehicleRequest->save();
            return response()->json(['success' => true]);
        }

        return response()->json(['error' => 'Foto no encontrada.'], 404);
    }

    /**
     * Comienza el viaje (Cambia estado a in_trip).
     */
    public function startTrip($id)
    {
        try {

            $vehicleRequest = VehicleRequest::with('vehicle')
                ->where('user_id', Auth::id())
                ->findOrFail($id);

            if ($vehicleRequest->status !== 'approved') {
                return back()->with('error', 'No se puede iniciar el viaje en el estado actual.');
            }

            if (!$vehicleRequest->vehicle ) {
                return back()->with('error', 'No se encontró el vehículo asociado a esta solicitud.');
            }

            // Validar que existan fotos de entrega (Opcional según requerimiento)
            // if (empty($vehicleRequest->delivery_photos)) {
            //     return back()->with('error', 'Debe subir fotos de recepción antes de comenzar el viaje.');
            // }

            $vehicleRequest->update(['status' => 'in_trip']);
            
            $vehicleRequest->vehicle->update([
                'status' => 'occupied',]);

            return back()->with('success', 'Viaje iniciado correctamente. ¡Buen viaje!');

        } catch (Exception $e) {
            Log::error('Error al iniciar viaje', [
                'user_id' => Auth::id(),
                'vehicle_request_id' => $id,
                'error' => $e->getMessage(),
            ]);
            return back()->with('error', 'Ocurrió un error al iniciar el viaje. Por favor intente nuevamente.');
        }
    }
}
