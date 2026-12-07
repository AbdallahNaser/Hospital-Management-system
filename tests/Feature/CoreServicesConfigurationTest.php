<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\CoreServicesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoreServicesConfigurationTest extends TestCase
{
    use DatabaseTransactions;

    private function createDoctorWithUser(): array
    {
        Role::firstOrCreate(
            ['name' => 'doctor', 'guard_name' => 'web'],
            ['display_name' => 'Doctor']
        );

        $user = User::create([
            'first_name' => 'Dr. Service',
            'last_name' => 'Tester',
            'email' => 'svc_doc_' . Str::lower(Str::random(8)) . '@example.com',
            'password' => Hash::make('password123'),
            'status' => User::ACTIVE,
            'type' => User::DOCTOR,
            'gender' => User::MALE,
            'language' => 'en',
            'countryid' => 'Egypt',
            'stateid' => 'Cairo',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('doctor');

        $doctor = Doctor::create([
            'user_id' => $user->id,
            'experience' => 5,
        ]);

        $doctor->services()->attach(Service::activeCore()->pluck('id')->all());

        return [$user, $doctor];
    }

    private function createPatientWithUser(): array
    {
        Role::firstOrCreate(
            ['name' => 'patient', 'guard_name' => 'web'],
            ['display_name' => 'Patient']
        );

        $user = User::create([
            'first_name' => 'Patient',
            'last_name' => 'Tester',
            'email' => 'svc_pat_' . Str::lower(Str::random(8)) . '@example.com',
            'password' => Hash::make('password123'),
            'status' => User::ACTIVE,
            'type' => User::PATIENT,
            'gender' => User::FEMALE,
            'language' => 'en',
            'countryid' => 'Egypt',
            'stateid' => 'Cairo',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('patient');

        $patient = Patient::create([
            'user_id' => $user->id,
            'patient_unique_id' => strtoupper(Str::random(8)),
        ]);

        return [$user, $patient];
    }

    public function test_only_the_four_core_services_are_active_with_exact_flutter_ids()
    {
        $activeServices = Service::where('status', Service::ACTIVE)->orderBy('id')->get();

        $this->assertCount(4, $activeServices);
        $this->assertEquals([1, 2, 3, 4], $activeServices->pluck('id')->all());
        $this->assertEquals([
            1 => 'Telemedicine',
            2 => 'Chat Medical',
            3 => 'Go Live',
            4 => 'Home Medical',
        ], $activeServices->pluck('name', 'id')->all());

        // Obsolete services (if present) must remain deactivated, never active
        $obsoleteActiveCount = Service::whereNotIn('id', Service::CORE_SERVICE_IDS)
            ->where('status', Service::ACTIVE)
            ->count();
        $this->assertSame(0, $obsoleteActiveCount);
    }

    public function test_services_api_returns_only_four_active_services_with_expected_keys()
    {
        $response = $this->getJson('/api/services');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $data = $response->json('data');
        $this->assertCount(4, $data);

        $mapped = [];
        foreach ($data as $item) {
            $mapped[$item['id']] = [
                'key' => $item['key'],
                'name' => $item['name'],
            ];
        }

        $this->assertEquals([
            1 => ['key' => 'telemed', 'name' => 'Telemedicine'],
            2 => ['key' => 'chatmed', 'name' => 'Chat Medical'],
            3 => ['key' => 'goLive', 'name' => 'Go Live'],
            4 => ['key' => 'homemed', 'name' => 'Home Medical'],
        ], $mapped);
    }

    public function test_doctor_service_configuration_allows_only_core_services_and_rejects_obsolete()
    {
        [$doctorUser, $doctor] = $this->createDoctorWithUser();
        Passport::actingAs($doctorUser);

        $editResponse = $this->getJson("/api/doctors/{$doctor->id}/edit-services");
        $editResponse->assertStatus(200);

        $services = $editResponse->json('services');
        $this->assertCount(4, $services);
        $this->assertEquals([1, 2, 3, 4], array_column($services, 'id'));
        $this->assertEquals(['telemed', 'chatmed', 'goLive', 'homemed'], array_column($services, 'key'));

        // Updating core services 1..4 succeeds
        $this->putJson("/api/doctors/{$doctor->id}/update-services", [
            'services' => [
                1 => ['activated' => true, 'price' => 300],
                2 => ['activated' => true, 'price' => 150],
                3 => ['activated' => false, 'price' => 400],
                4 => ['activated' => true, 'price' => 600],
            ],
        ])->assertStatus(200);

        // Updating obsolete service ID 5 is rejected with 422
        $this->putJson("/api/doctors/{$doctor->id}/update-services", [
            'services' => [
                5 => ['activated' => true, 'price' => 100],
            ],
        ])->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_filter_doctors_by_activated_service_accepts_core_and_rejects_obsolete()
    {
        [$doctorUser, $doctor] = $this->createDoctorWithUser();
        [$patientUser] = $this->createPatientWithUser();

        $doctor->services()->updateExistingPivot(Service::HOME_MED_ID, ['activated' => true, 'price' => 550]);

        Passport::actingAs($patientUser);

        foreach (Service::CORE_SERVICE_IDS as $serviceId) {
            $this->getJson("/api/doctors/activated-service/{$serviceId}")
                ->assertStatus(200)
                ->assertJsonStructure(['doctors']);
        }

        // Obsolete / invalid service IDs rejected
        $this->getJson('/api/doctors/activated-service/5')
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->getJson('/api/doctors/activated-service/999')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_appointment_creation_succeeds_for_each_core_service_and_rejects_obsolete()
    {
        [, $doctor] = $this->createDoctorWithUser();
        [$patientUser] = $this->createPatientWithUser();

        Passport::actingAs($patientUser);

        foreach (Service::CORE_SERVICE_IDS as $serviceId) {
            $response = $this->postJson('/api/patients/appointments', [
                'doctor_id' => $doctor->id,
                'service_id' => $serviceId,
                'date' => '2026-12-25',
                'from_time' => '09:00',
                'from_time_type' => 'AM',
                'to_time' => '09:30',
                'to_time_type' => 'AM',
                'payable_amount' => 250,
                'description' => "Booking for service {$serviceId}",
            ]);

            $response->assertStatus(200)
                ->assertJsonStructure(['data' => ['appointmentId'], 'message']);
        }

        // Obsolete service IDs 5 & 6 and unknown ID 99 must be rejected with 422
        foreach ([5, 6, 99] as $invalidServiceId) {
            $this->postJson('/api/patients/appointments', [
                'doctor_id' => $doctor->id,
                'service_id' => $invalidServiceId,
                'date' => '2026-12-25',
                'from_time' => '10:00',
                'from_time_type' => 'AM',
                'to_time' => '10:30',
                'to_time_type' => 'AM',
            ])->assertStatus(422)
                ->assertJson(['success' => false]);
        }
    }

    public function test_historical_appointment_with_inactive_service_remains_accessible()
    {
        [, $doctor] = $this->createDoctorWithUser();
        [$patientUser, $patient] = $this->createPatientWithUser();

        $inactiveService = Service::whereNotIn('id', Service::CORE_SERVICE_IDS)->first();
        if (! $inactiveService) {
            $categoryId = DB::table('service_categories')->orderBy('id')->value('id');
            $inactiveService = Service::create([
                'category_id' => $categoryId,
                'name' => 'Legacy Vaccine',
                'charges' => '500',
                'status' => Service::DEACTIVE,
                'short_description' => 'Legacy service.',
            ]);
        }

        $historicalAppointment = Appointment::create([
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'service_id' => $inactiveService->id,
            'date' => '2026-10-01',
            'from_time' => '09:00:00',
            'from_time_type' => 'AM',
            'to_time' => '09:30:00',
            'to_time_type' => 'AM',
            'status' => Appointment::CHECK_OUT,
            'description' => 'Historical record',
            'payable_amount' => '500',
            'appointment_unique_id' => strtoupper(Str::random(10)),
            'payment_type' => Appointment::PAID,
            'payment_method' => Appointment::MANUALLY,
        ]);

        Passport::actingAs($patientUser);

        $response = $this->getJson("/api/patients/appointments/{$historicalAppointment->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'appointment' => [
                    'id' => $historicalAppointment->id,
                    'service_id' => $inactiveService->id,
                    'services' => [
                        'id' => $inactiveService->id,
                        'name' => $inactiveService->name,
                    ],
                ],
            ]);
    }

    public function test_new_doctor_registration_attaches_only_four_core_services()
    {
        $specialization = Specialization::first();
        if (! $specialization) {
            $specialization = Specialization::create(['name' => 'General Medicine']);
        }

        $email = 'reg_doc_' . Str::lower(Str::random(8)) . '@example.com';

        $response = $this->postJson('/api/registerdoctor', [
            'first_name' => 'Dr. New',
            'last_name' => 'Doctor',
            'email' => $email,
            'password' => '12345678',
            'password_confirmation' => '12345678',
            'specializations' => [$specialization->id],
            'gender' => User::MALE,
            'countryid' => 'Egypt',
            'stateid' => 'Cairo',
        ]);

        $response->assertStatus(200);

        $user = User::whereEmail($email)->firstOrFail();
        $attachedIds = $user->doctor->services()->orderBy('services.id')->pluck('services.id')->all();
        $this->assertEquals([1, 2, 3, 4], $attachedIds);
    }

    public function test_core_services_seeder_is_idempotent_and_preserves_custom_doctor_prices()
    {
        [, $doctor] = $this->createDoctorWithUser();
        $doctor->services()->updateExistingPivot(Service::TELEMED_ID, ['activated' => true, 'price' => 777]);

        $this->seed(CoreServicesSeeder::class);
        $this->seed(CoreServicesSeeder::class);

        $this->assertCount(4, Service::where('status', Service::ACTIVE)->get());

        $pivot = DB::table('service_doctor')
            ->where('doctor_id', $doctor->id)
            ->where('service_id', Service::TELEMED_ID)
            ->first();

        $this->assertEquals(777, (float) $pivot->price);
    }
}
