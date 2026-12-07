<?php

namespace App\Http\Controllers;

use Exception;
use Carbon\Carbon;
use App\Models\City;
use App\Models\User;
use App\Models\State;
use App\Models\Visit;
use App\Models\Doctor;
use App\Models\Country;
use App\Models\Service;
use Laracasts\Flash\Flash;
use App\Models\Appointment;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\DoctorSession;
use App\Models\Patient;
use App\Models\ServiceDoctor;
use App\Models\Specialization;
use App\DataTable\UserDataTable;
use Yajra\DataTables\DataTables;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;

use Illuminate\Contracts\View\Factory;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use Illuminate\Contracts\Foundation\Application;
use App\Http\Requests\CreateQualificationRequest;
use App\Http\Requests\UpdateChangePasswordRequest;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class UserController extends AppBaseController
{
    /**
     * @var UserRepository
     */
    public $userRepo;

    /**
     * UserController constructor.
     *
     * @param  UserRepository  $userRepository
     */
    public function __construct(UserRepository $userRepository)
    {
        $this->userRepo = $userRepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @param  Request  $request
     * @return Application|Factory|View
     *
     * @throws Exception
     */
    public function index(Request $request)
    {

        if (auth::check()) {
            $years = [];
            $currentYear = Carbon::now()->format('Y');
            for ($year = 1960; $year <= $currentYear; $year++) {
                $years[$year] = $year;
            }

            $status = User::STATUS;

            return view('doctors.index', compact('years', 'status'));
        }
        return view('doctors.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Application|Factory|View
     */
    public function create()
    {
        $specializations = Specialization::pluck('name', 'id')->toArray();
        $country = $this->userRepo->getCountries();
        $bloodGroup = Doctor::BLOOD_GROUP_ARRAY;

        return view('doctors.create', compact('specializations', 'country', 'bloodGroup'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  CreateUserRequest  $request
     * @return Application|RedirectResponse|Redirector
     */
    public function store(CreateUserRequest $request)
    {
        $input = $request->all();
        $this->userRepo->store($input);

        Flash::success(__('messages.flash.doctor_create'));

        return redirect(route('doctors.index'));
    }

    public function storeDoctor(CreateUserRequest $request)
    {
        $input = $request->all();
        //   $this->userRepo->store($input);

        $addressInputArray = Arr::only(
            $input,
            ['address1', 'address2', 'country_id', 'city_id', 'state_id', 'postal_code']
        );
        $doctorArray = Arr::only($input, ['experience', 'twitter_url', 'linkedin_url', 'instagram_url']);
        $specialization = $input['specializations'];
        try {
            DB::beginTransaction();
            $input['email'] = setEmailLowerCase($input['email']);
            $input['status'] = (isset($input['status'])) ? 0 : 1;
            $input['password'] = Hash::make($input['password']);
            $input['type'] = User::DOCTOR;
            $doctor = User::create($input);
            $doctor->assignRole('doctor');
            $doctor->address()->create($addressInputArray);
            $createDoctor = $doctor->doctor()->create($doctorArray);
            $services = Service::activeCore()->get();

            $createDoctor->services()->attach($services);
            $createDoctor->specializations()->sync($specialization);
            if (isset($input['profile']) && !empty('profile')) {
                $doctor->addMedia($input['profile'])->toMediaCollection(User::PROFILE, config('app.media_disc'));
            }

            DB::commit();


            if ($request->expectsJson()) {
                $token = $doctor->createToken('abdallah')->accessToken;
                return response()->json(['token' => $token], 200);
            }


            Flash::success(__('messages.flash.doctor_create'));

            if (Auth::check()) {
                return redirect(route('doctors.index'));
            }
            return redirect(route('login'));
        } catch (\Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @param  Doctor  $doctor
     * @return Application|Factory|View|RedirectResponse
     *
     * @throws Exception
     */
    public function show(Doctor $doctor)
    {
        if (getLogInUser()->hasRole('patient')) {
            $doctorAppointment = Appointment::whereDoctorId($doctor->id)->wherePatientId(getLogInUser()->patient->id);
            if (!$doctorAppointment->exists()) {
                return redirect()->back();
            }
        }

        $doctorDetailData = $this->userRepo->doctorDetail($doctor);
        $countryid = $doctor->user->countryid;
    $cityid = $doctor->user->stateid;

        return view('doctors.show', compact('doctor', 'doctorDetailData','countryid','cityid'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  Doctor  $doctor
     * @return Application|Factory|View
     */
    public function edit(Doctor $doctor)
    {
        $user = $doctor->user()->first();
        $qualifications = $user->qualifications()->get();
        $data = $this->userRepo->getSpecializationsData($doctor);
        $bloodGroup = Doctor::BLOOD_GROUP_ARRAY;
        $countries = $this->userRepo->getCountries();
        $state = $cities = null;
        $years = [];
        $currentYear = Carbon::now()->format('Y');
        for ($year = 1960; $year <= $currentYear; $year++) {
            $years[$year] = $year;
        }
        if (isset($countryId)) {
            $state = getStates($data['countryId']->toArray());
        }
        if (isset($stateId)) {
            $cities = getCities($data['stateId']->toArray());
        }



        return view(
            'doctors.edit',
            compact('user', 'qualifications', 'data', 'doctor', 'countries', 'state', 'cities', 'years', 'bloodGroup')
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  UpdateUserRequest  $request
     * @param  Doctor  $doctor
     * @return JsonResponse
     */
    public function update(UpdateUserRequest $request, Doctor $doctor)
    {
        $input = $request->all();
        $this->userRepo->update($input, $doctor);

        Flash::success(__('messages.flash.doctor_update'));

        return $this->sendSuccess(__('messages.flash.doctor_update'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  Doctor  $doctor
     * @return JsonResponse
     */
    public function destroy(Doctor $doctor)
    {
        $existAppointment = Appointment::whereDoctorId($doctor->id)->exists();
        $existVisit = Visit::whereDoctorId($doctor->id)->exists();

        if ($existAppointment || $existVisit) {
            return $this->sendError(__('messages.flash.doctor_use'));
        }

        try {
            DB::beginTransaction();
            $doctor->user->delete();
            $doctor->user->media()->delete();
            $doctor->user->address()->delete();
            $doctor->user->doctor()->delete();
            DB::commit();

            return $this->sendSuccess(__('messages.flash.doctor_delete'));
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return Application|Factory|View
     */
    public function editProfile(Request $request)
    {
        $user = Auth::user();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'product retrieved successfully',
                'data' => $user
            ]);
        }


        return view('profile.index', compact('user'));
    }

    /**
     * @param  UpdateUserProfileRequest  $request
     * @return Application
     */
    public function updateProfile(UpdateUserProfileRequest $request)
    {

        if ($request->expectsJson()) {

            $user = auth()->user();

           

            // Update the user's data
            $user->update($request->only([
                'first_name',
                'email',
                'contact',
                'dob',
                'gender',
                'title',
                'description',

            ]));

            if (getLogInUser()->hasRole('patient')) {
                if (! empty($request['image'])) {
                    $user->clearMediaCollection(Patient::PROFILE);
                    $user->patient->media()->delete();
                    $user->patient->addMedia($request['image'])->toMediaCollection(Patient::PROFILE,
                        config('app.media_disc'));
                }
            } else {
                if ((! empty($request['image']))) {
                    $user->clearMediaCollection(User::PROFILE);
                    $user->media()->delete();
                    $user->addMedia($request['image'])->toMediaCollection(User::PROFILE, config('app.media_disc'));
                }
              /*  else{
                    return response()->json([
                        'success' => false,
                        'message' => 'User dont have image ',
                    ]);
                }*/
            }


            return response()->json([
                'success' => true,
                'message' => 'User information updated successfully',
                'data' => $user
            ]);
        }

        /* $x=1;

        if ($request->expectsJson()) 
        {
            $x=2;
        }*/
        $this->userRepo->updateProfile($request->all());

        Flash::success(__('messages.flash.user_profile_update'));

        return redirect(route('profile.setting'));
    }

    /**
     * @param  UpdateChangePasswordRequest  $request
     * @return JsonResponse
     */
    public function changePassword(UpdateChangePasswordRequest $request)
    {
        $input = $request->all();

        try {
            /** @var User $user */
            $user = Auth::user();
            if (!Hash::check($input['current_password'], $user->password)) {
                return $this->sendError(__('messages.flash.current_invalid'));
            }
            $input['password'] = Hash::make($input['new_password']);
            $user->update($input);

            return $this->sendSuccess(__('messages.flash.password_update'));
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function getStates(Request $request)
    {
        $countryId = $request->data;
        $states = getStates($countryId);

        return $this->sendResponse($states, __('messages.flash.retrieve'));
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function getCity(Request $request)
    {
        $state = $request->state;
        $cities = getCities($state);

        return $this->sendResponse($cities, __('messages.flash.retrieve'));
    }

    /**
     * @param  Request  $request
     * @return mixed
     */
    public function sessionData(Request $request)
    {
        $doctorSession = DoctorSession::whereDoctorId($request->doctorId)->first();

        return $this->sendResponse($doctorSession, __('messages.flash.session_retrieve'));
    }

    /**
     * @param  CreateQualificationRequest  $request
     * @param  Doctor  $doctor
     * @return mixed
     */
    public function addQualification(CreateQualificationRequest $request, Doctor $doctor)
    {
        $this->userRepo->addQualification($request->all());

        return $this->sendSuccess(__('messages.flash.qualification_create'));
    }

    /**
     * @param  Doctor  $doctor
     * @param  Request  $request
     * @return Application|RedirectResponse|Redirector
     *
     * @throws Exception
     */
    public function doctorAppointment(Doctor $doctor, Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of((new UserDataTable())->getAppointment($request->only([
                'status', 'doctorId', 'filter_date',
            ])))->make(true);
        }

        return redirect(route('doctors.index'));
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function changeDoctorStatus(Request $request)
    {
        $doctor = User::findOrFail($request->id);
        $doctor->update(['status' => !$doctor->status]);

        return $this->sendResponse($doctor, __('messages.flash.status_update'));
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function updateLanguage(Request $request): JsonResponse
    {
        $language = $request->get('language');

        $user = getLogInUser();
        $user->update(['language' => $language]);

        return $this->sendSuccess(__('messages.flash.language_update'));
    }

    /**
     * @param  int  $id
     *  @return RedirectResponse
     */
    public function impersonate($id)
    {
        $user = User::findOrFail($id);
        getLogInUser()->impersonate($user);
        if ($user->hasRole('doctor')) {
            return redirect()->route('doctors.dashboard');
        } elseif ($user->hasRole('patient')) {
            return redirect()->route('patients.dashboard');
        }

        return redirect()->route('admin.dashboard');
    }

    /**
     * @return RedirectResponse
     */
    public function impersonateLeave()
    {
        getLogInUser()->leaveImpersonation();

        return redirect()->route('admin.dashboard');
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function emailVerified(Request $request)
    {
        $user = User::findOrFail($request->id);
        if ($request->value) {
            $user->update([
                'email_verified_at' => Carbon::now(),
            ]);
        } else {
            $user->update([
                'email_verified_at' => null,
            ]);
        }

        return $this->sendResponse($user, __('messages.flash.verified_email'));
    }

    /**
     * @param  Request  $request
     * @return JsonResponse
     */
    public function emailNotification(Request $request)
    {
        $input = $request->all();
        $user = getLogInUser();
        $user->update([
            'email_notification' => isset($input['email_notification']) ? $input['email_notification'] : 0,
        ]);

        return $this->sendResponse($user, __('messages.flash.email_notification'));
    }

    /**
     * @param $userId
     * @return JsonResponse
     */
    public function resendEmailVerification($userId)
    {
        $user = User::findOrFail($userId);
        if ($user->hasVerifiedEmail()) {
            return $this->sendError(__('messages.flash.user_already_verified'));
        }

        $user->sendEmailVerificationNotification();

        return $this->sendSuccess(__('messages.flash.notification_send'));
    }

    /**
     * @return JsonResponse
     */
    public function updateDarkMode(): JsonResponse
    {
        $user = Auth::user();
        $darkEnabled = $user->dark_mode == true;
        $user->update([
            'dark_mode' => !$darkEnabled,
        ]);

        return $this->sendSuccess(__('messages.flash.theme_change'));
    }







    public function doctorsWithActivatedService($serviceId)
    {
        if (! Service::activeCore()->where('services.id', $serviceId)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Selected service is not available.',
                'doctors' => [],
            ], 422);
        }

        $doctors = Doctor::with('user')
            ->whereHas('services', function ($query) use ($serviceId) {
                $query->where('service_id', $serviceId)
                    ->where('services.status', Service::ACTIVE)
                    ->where('activated', true);
            })
            ->get();

        return response()->json(['doctors' => $doctors]);
    }







    public function neweditServices(Request $request, $doctorId)
    {
        $user = auth()->user();

        if (! $user || ($user->hasRole('doctor') && (! $user->doctor || (int) $user->doctor->id !== (int) $doctorId))) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorized to access these services.',
                ], 403);
            }

            abort(403, 'Unauthorized');
        }

        $doctor = Doctor::findOrFail($doctorId);
        $services = $doctor->services()
            ->whereIn('services.id', Service::CORE_SERVICE_IDS)
            ->where('services.status', Service::ACTIVE)
            ->orderBy('services.id', 'asc')
            ->get();

        // Retrieve the doctor's active core services and pivot data
        $servicesData = $services->map(function ($service) {
            return [
                'id' => $service->id,
                'key' => $service->service_key,
                'name' => $service->name,
                'activated' => (bool) $service->pivot->activated,
                'price' => $service->pivot->price,
            ];
        })->values();

        if (request()->expectsJson()) {
            return response()->json([
                'doctor_name' => $doctor->user->first_name,
                'services' => $servicesData,
            ]);
        }

        return view('doctors.edit-services', compact('doctor', 'services', 'servicesData'));
    }



    public function updateServices(Request $request, $doctorId)
    {
        $user = auth()->user();

        if (! $user || ($user->hasRole('doctor') && (! $user->doctor || (int) $user->doctor->id !== (int) $doctorId))) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorized to update these services.',
                ], 403);
            }

            abort(403, 'Unauthorized');
        }

        $doctor = Doctor::findOrFail($doctorId);
        $requestedServices = $request->input('services');

        if (! is_array($requestedServices) || empty($requestedServices)) {
            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'The services field must be a non-empty object/array.',
                ], 422);
            }

            return redirect()->back()->withErrors(['services' => 'Please select valid services.']);
        }

        $allowedServiceIds = Service::activeCore()->pluck('id')->all();

        foreach ($requestedServices as $serviceId => $data) {
            if (! in_array((int) $serviceId, $allowedServiceIds, true)) {
                if (request()->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => "Service ID {$serviceId} is not supported or is inactive. Allowed service IDs are 1, 2, 3, and 4.",
                    ], 422);
                }

                return redirect()->back()->withErrors(['services' => "Service ID {$serviceId} is not supported."]);
            }
        }

        // Update activation status and price for each allowed core service
        foreach ($requestedServices as $serviceId => $data) {
            $activated = isset($data['activated']) ? (bool) $data['activated'] : false;
            $price = (isset($data['price']) && $data['price'] !== '') ? $data['price'] : 0;

            $doctor->services()->syncWithoutDetaching([
                (int) $serviceId => [
                    'activated' => $activated,
                    'price' => $price,
                ],
            ]);

            $doctor->services()->updateExistingPivot((int) $serviceId, [
                'activated' => $activated,
                'price' => $price,
            ]);
        }

        $services = $doctor->services()
            ->whereIn('services.id', Service::CORE_SERVICE_IDS)
            ->where('services.status', Service::ACTIVE)
            ->orderBy('services.id', 'asc')
            ->get();

        if (request()->expectsJson()) {
            return response()->json(['message' => 'Services updated successfully']);
        }

        return view('doctors.edit-services', compact('doctor', 'services'))->with('success', 'Services updated successfully');
    }



    //-------------------update password-------------------
    public function updatePassword(Request $request)
    {
        // Validate the new password input and confirm password
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        // Hash the new password
        $hashedPassword = bcrypt($request->input('password'));

        // Get the currently logged-in user
        $user = Auth::user();

        // Update the user's password
        $user->password = $hashedPassword;
        $user->save();

        if (request()->expectsJson()) 
        {
            return response()->json("password updated successfully");
        }  

        // Redirect to a success page or return a response
        return redirect(route('profile.setting'));
    }


    public function viewupdatePassword()
    {
        return view('profile.change_password_modal');
    }

    public function currentUser(Request $request)
    {
        return $request->user();
    }

    public function logout(Request $request)
    {
        $request->user()->token()->revoke();

        return response()->json(['message' => 'Successfully logged out']);
    }
}
