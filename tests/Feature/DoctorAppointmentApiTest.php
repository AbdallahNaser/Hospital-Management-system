<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorAppointmentApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 3, 10, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createDoctorWithUser(string $emailPrefix = 'doctor'): array
    {
        Role::firstOrCreate(
            ['name' => 'doctor', 'guard_name' => 'web'],
            ['display_name' => 'Doctor']
        );

        $user = User::create([
            'first_name' => 'Dr. Test',
            'last_name' => ucfirst($emailPrefix),
            'email' => $emailPrefix . '_' . Str::lower(Str::random(8)) . '@example.com',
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

        return [$user, $doctor];
    }

    private function createPatientWithUser(): array
    {
        Role::firstOrCreate(
            ['name' => 'patient', 'guard_name' => 'web'],
            ['display_name' => 'Patient']
        );

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Patient',
            'email' => 'patient_' . Str::lower(Str::random(8)) . '@example.com',
            'password' => Hash::make('password123'),
            'status' => User::ACTIVE,
            'type' => User::PATIENT,
            'gender' => User::MALE,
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

    private function createService(): Service
    {
        $category = ServiceCategory::create([
            'name' => 'Test Category ' . Str::random(5),
        ]);

        return Service::create([
            'category_id' => $category->id,
            'name' => 'Consultation ' . Str::random(5),
            'charges' => 250,
            'status' => Service::ACTIVE,
            'short_description' => 'General consultation service.',
        ]);
    }

    private function createAppointment(Doctor $doctor, Patient $patient, Service $service, string $date, int $status = Appointment::BOOKED, string $fromTime = '09:00:00'): Appointment
    {
        return Appointment::create([
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'date' => $date,
            'from_time' => $fromTime,
            'from_time_type' => 'AM',
            'to_time' => '09:30:00',
            'to_time_type' => 'AM',
            'status' => $status,
            'description' => 'Test appointment',
            'payable_amount' => '250',
            'appointment_unique_id' => strtoupper(Str::random(10)),
            'payment_type' => Appointment::PENDING,
            'payment_method' => Appointment::MANUALLY,
        ]);
    }

    public function test_authenticated_doctor_retrieves_future_appointments_including_booked_and_cancelled_statuses()
    {
        [$doctorUser, $doctor] = $this->createDoctorWithUser('target_doc');
        [, $patient] = $this->createPatientWithUser();
        $service = $this->createService();

        $pastAppointment = $this->createAppointment($doctor, $patient, $service, '2026-12-01', Appointment::BOOKED);
        $todayAppointment = $this->createAppointment($doctor, $patient, $service, '2026-12-03', Appointment::BOOKED);
        $futureBooked = $this->createAppointment($doctor, $patient, $service, '2026-12-25', Appointment::BOOKED, '09:00:00');
        $futureCancelled = $this->createAppointment($doctor, $patient, $service, '2026-12-25', Appointment::CANCELLED, '10:00:00');

        Passport::actingAs($doctorUser);

        $response = $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor');

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertIsArray($data);
        $this->assertCount(2, $data);

        $returnedIds = array_column($data, 'id');
        $this->assertEquals([$futureBooked->id, $futureCancelled->id], $returnedIds);
        $this->assertNotContains($pastAppointment->id, $returnedIds);
        $this->assertNotContains($todayAppointment->id, $returnedIds);

        $this->assertEquals(Appointment::BOOKED, $data[0]['status']);
        $this->assertEquals(Appointment::CANCELLED, $data[1]['status']);
        $this->assertEquals($doctor->id, $data[0]['doctor_id']);
        $this->assertArrayHasKey('doctor', $data[0]);
        $this->assertArrayHasKey('patient', $data[0]);
        $this->assertArrayHasKey('services', $data[0]);
    }

    public function test_authenticated_doctor_retrieves_appointments_for_specific_date_with_both_statuses()
    {
        [$doctorUser, $doctor] = $this->createDoctorWithUser('date_doc');
        [, $patient] = $this->createPatientWithUser();
        $service = $this->createService();

        $bookedOnDate = $this->createAppointment($doctor, $patient, $service, '2026-12-25', Appointment::BOOKED, '09:00:00');
        $cancelledOnDate = $this->createAppointment($doctor, $patient, $service, '2026-12-25', Appointment::CANCELLED, '10:00:00');
        $otherDate = $this->createAppointment($doctor, $patient, $service, '2026-12-26', Appointment::BOOKED);

        Passport::actingAs($doctorUser);

        $response = $this->getJson('/api/doctors/dateappointments/2026-12-25');

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertIsArray($data);
        $this->assertCount(2, $data);

        $returnedIds = array_column($data, 'id');
        $this->assertEquals([$bookedOnDate->id, $cancelledOnDate->id], $returnedIds);
        $this->assertNotContains($otherDate->id, $returnedIds);
        $this->assertEquals(Appointment::BOOKED, $data[0]['status']);
        $this->assertEquals(Appointment::CANCELLED, $data[1]['status']);
        $this->assertArrayHasKey('doctor', $data[0]);
        $this->assertArrayHasKey('patient', $data[0]);
        $this->assertArrayHasKey('services', $data[0]);
    }

    public function test_doctor_cannot_retrieve_another_doctors_appointments()
    {
        [$doctorOneUser, $doctorOne] = $this->createDoctorWithUser('doc_one');
        [, $doctorTwo] = $this->createDoctorWithUser('doc_two');
        [, $patient] = $this->createPatientWithUser();
        $service = $this->createService();

        $ownAppointment = $this->createAppointment($doctorOne, $patient, $service, '2026-12-25', Appointment::BOOKED);
        $otherDoctorAppointment = $this->createAppointment($doctorTwo, $patient, $service, '2026-12-25', Appointment::BOOKED);

        Passport::actingAs($doctorOneUser);

        // Even if client passes another doctor_id as query param, it must be ignored
        $comingResponse = $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor?doctor_id=' . $doctorTwo->id);
        $comingResponse->assertStatus(200);
        $comingIds = array_column($comingResponse->json(), 'id');
        $this->assertEquals([$ownAppointment->id], $comingIds);
        $this->assertNotContains($otherDoctorAppointment->id, $comingIds);

        $dateResponse = $this->getJson('/api/doctors/dateappointments/2026-12-25?doctor_id=' . $doctorTwo->id);
        $dateResponse->assertStatus(200);
        $dateIds = array_column($dateResponse->json(), 'id');
        $this->assertEquals([$ownAppointment->id], $dateIds);
        $this->assertNotContains($otherDoctorAppointment->id, $dateIds);
    }

    public function test_unauthenticated_requests_receive_http_401()
    {
        $comingResponse = $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor');
        $comingResponse->assertStatus(401)
            ->assertJson(['success' => false]);

        $dateResponse = $this->getJson('/api/doctors/dateappointments/2026-12-25');
        $dateResponse->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_authenticated_user_without_doctor_record_receives_http_404()
    {
        Role::firstOrCreate(
            ['name' => 'doctor', 'guard_name' => 'web'],
            ['display_name' => 'Doctor']
        );

        $orphanDoctorUser = User::create([
            'first_name' => 'Orphan',
            'last_name' => 'Doctor',
            'email' => 'orphan_doc_' . Str::lower(Str::random(8)) . '@example.com',
            'password' => Hash::make('password123'),
            'status' => User::ACTIVE,
            'type' => User::DOCTOR,
            'gender' => User::MALE,
            'language' => 'en',
            'countryid' => 'Egypt',
            'stateid' => 'Cairo',
            'email_verified_at' => now(),
        ]);
        $orphanDoctorUser->assignRole('doctor');

        Passport::actingAs($orphanDoctorUser);

        $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Doctor not found.',
            ]);

        $this->getJson('/api/doctors/dateappointments/2026-12-25')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Doctor not found.',
            ]);
    }

    public function test_patient_role_user_is_forbidden_from_doctor_endpoints()
    {
        [$patientUser] = $this->createPatientWithUser();

        Passport::actingAs($patientUser);

        $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->getJson('/api/doctors/dateappointments/2026-12-25')
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_date_with_no_appointments_returns_empty_json_array()
    {
        [$doctorUser] = $this->createDoctorWithUser('empty_doc');

        Passport::actingAs($doctorUser);

        $this->getJson('/api/doctors/dateappointments/2026-12-30')
            ->assertStatus(200)
            ->assertExactJson([]);

        $this->getJson('/api/doctors/getAllComingAppointmentsForDoctor')
            ->assertStatus(200)
            ->assertExactJson([]);
    }

    public function test_invalid_date_input_is_rejected_with_http_422()
    {
        [$doctorUser] = $this->createDoctorWithUser('invalid_date_doc');

        Passport::actingAs($doctorUser);

        foreach (['not-a-date', '2026-13-45', '2026-02-30', '25-12-2026'] as $invalidDate) {
            $this->getJson('/api/doctors/dateappointments/' . $invalidDate)
                ->assertStatus(422)
                ->assertJson(['success' => false])
                ->assertJsonStructure(['success', 'message', 'errors' => ['date']]);
        }
    }
}
