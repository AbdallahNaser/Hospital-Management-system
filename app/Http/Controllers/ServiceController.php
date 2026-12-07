<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateServicesRequest;
use App\Http\Requests\UpdateServicesRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Repositories\ServicesRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Laracasts\Flash\Flash;

class ServiceController extends AppBaseController
{
    /** @var ServicesRepository */
    private $servicesRepository;

    public function __construct(ServicesRepository $servicesRepo)
    {
        $this->servicesRepository = $servicesRepo;
    }

    /**
     * @return Application|Factory|View
     */
    public function index()
    {
        $status = Service::STATUS;

        return view('services.index', compact('status'));
    }

    /**
     * Show the form for creating a new Services.
     *
     * @return Application|Factory|View
     */
    public function create()
    {
        $data = $this->servicesRepository->prepareData();

        return view('services.create', compact('data'));
    }

    /**
     * Store a newly created Services in storage.
     *
     * @param  CreateServicesRequest  $request
     * @return Application|RedirectResponse|Redirector
     */
    public function store(CreateServicesRequest $request)
    {
        $input = $request->all();
        $this->servicesRepository->store($input);

        Flash::success(__('messages.flash.service_create'));

        return redirect(route('services.index'));
    }

    /**
     * Show the form for editing the specified Services.
     *
     * @param  Service  $service
     * @return Application|Factory|View
     */
    public function edit(Service $service)
    {
        $data = $this->servicesRepository->prepareData();
        $selectedDoctor = $service->serviceDoctors()->pluck('doctor_id')->toArray();

        return view('services.edit', compact('service', 'data', 'selectedDoctor'));
    }

    /**
     * Update the specified Services in storage.
     *
     * @param  UpdateServicesRequest  $request
     * @param  Service  $service
     * @return Application|Redirector|RedirectResponse
     */
    public function update(UpdateServicesRequest $request, Service $service)
    {
        $this->servicesRepository->update($request->all(), $service);

        Flash::success(__('messages.flash.service_update'));

        return redirect(route('services.index'));
    }

    /**
     * Remove the specified Services from storage.
     *
     * @param  Service  $service
     * @return JsonResponse
     */
    public function destroy(Service $service): JsonResponse
    {
        if (in_array((int) $service->id, Service::CORE_SERVICE_IDS, true)) {
            return $this->sendError('Core medical services cannot be deleted.');
        }

        $checkRecord = Appointment::whereServiceId($service->id)->exists();

        if ($checkRecord) {
            return $this->sendError(__('messages.flash.service_use'));
        }
        $service->delete();

        return $this->sendSuccess(__('messages.flash.service_delete'));
    }

    /**
     * Return only the active core medical services for API clients (IDs 1..4).
     *
     * @return JsonResponse
     */
    public function apiIndex(): JsonResponse
    {
        $services = Service::activeCore()->get()->map(function (Service $service) {
            return [
                'id' => $service->id,
                'key' => $service->service_key,
                'name' => $service->name,
                'charges' => $service->charges,
                'status' => $service->status,
                'short_description' => $service->short_description,
                'icon' => $service->icon,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Active services retrieved successfully.',
            'data' => $services,
        ], 200);
    }

    public function getService(Request $request)
    {
        $doctor_id = $request->appointmentDoctorId;
        $service = Service::activeCore()
            ->with('serviceDoctors')
            ->whereHas('doctors', function ($q) use ($doctor_id) {
                $q->where('doctor_id', $doctor_id)
                    ->where('service_doctor.activated', true);
            })
            ->get();

        return $this->sendResponse($service, __('messages.flash.retrieve'));
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function getCharge(Request $request)
    {
        $chargeId = $request->chargeId;
        $charge = Service::activeCore()->find($chargeId);

        return $this->sendResponse($charge, __('messages.flash.retrieve'));
    }

    /**
     * @param  Request  $request
     * @return mixed
     */
    public function changeServiceStatus(Request $request)
    {
        $service = Service::findOrFail($request->id);

        if (! $service->status && ! in_array((int) $service->id, Service::CORE_SERVICE_IDS, true)) {
            return $this->sendError('Obsolete services cannot be activated.');
        }

        $service->update(['status' => ! $service->status]);

        return $this->sendResponse($service, __('messages.flash.status_update'));
    }
}
