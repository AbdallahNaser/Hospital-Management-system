<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthApiLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_doctor_login_returns_token_and_doctor_id()
    {
        Role::firstOrCreate(
            ['name' => 'doctor', 'guard_name' => 'web'],
            ['display_name' => 'Doctor']
        );

        $email = 'login_doc_' . Str::lower(Str::random(8)) . '@example.com';

        $user = User::create([
            'first_name' => 'Dr. Login',
            'last_name' => 'Test',
            'email' => $email,
            'password' => Hash::make('secret123'),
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
            'experience' => 4,
        ]);

        $response = $this->postJson('/api/logindoctor', [
            'email' => $email,
            'password' => 'secret123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['token', 'user_id', 'doctor_id'])
            ->assertJson([
                'user_id' => $user->id,
                'doctor_id' => $doctor->id,
            ]);

        $this->assertArrayNotHasKey('patient_id', $response->json());
    }

    public function test_patient_login_returns_token_and_patient_id()
    {
        Role::firstOrCreate(
            ['name' => 'patient', 'guard_name' => 'web'],
            ['display_name' => 'Patient']
        );

        $email = 'login_pat_' . Str::lower(Str::random(8)) . '@example.com';

        $user = User::create([
            'first_name' => 'Patient',
            'last_name' => 'Login',
            'email' => $email,
            'password' => Hash::make('secret123'),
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

        $response = $this->postJson('/api/loginpatient', [
            'email' => $email,
            'password' => 'secret123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['token', 'user_id', 'patient_id'])
            ->assertJson([
                'user_id' => $user->id,
                'patient_id' => $patient->id,
            ]);

        $this->assertArrayNotHasKey('doctor_id', $response->json());
    }

    public function test_invalid_credentials_return_401()
    {
        $this->postJson('/api/logindoctor', [
            'email' => 'nonexistent@example.com',
            'password' => 'wrongpass',
        ])->assertStatus(401);

        $this->postJson('/api/loginpatient', [
            'email' => 'nonexistent@example.com',
            'password' => 'wrongpass',
        ])->assertStatus(401);
    }
}
