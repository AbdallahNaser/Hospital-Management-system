<?php

namespace Tests\Feature;

use App\Http\Livewire\ServiceTable;
use App\Http\Livewire\SpecializationTable;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSpecializationsAndServicesTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'clinic_admin', 'guard_name' => 'web'],
            ['display_name' => 'Clinic Admin']
        );

        foreach (['manage_admin_dashboard', 'manage_specialities', 'manage_services'] as $permName) {
            $perm = Permission::firstOrCreate(
                ['name' => $permName, 'guard_name' => 'web'],
                ['display_name' => $permName]
            );
            if (! $role->hasPermissionTo($perm)) {
                $role->givePermissionTo($perm);
            }
        }

        $admin = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin_test_' . Str::lower(Str::random(8)) . '@example.com',
            'password' => Hash::make('password123'),
            'status' => User::ACTIVE,
            'type' => User::ADMIN,
            'gender' => User::MALE,
            'language' => 'en',
            'countryid' => 'Egypt',
            'stateid' => 'Cairo',
            'email_verified_at' => now(),
        ]);

        $admin->assignRole('clinic_admin');

        return $admin;
    }

    public function test_allspecializations_api_returns_all_specializations()
    {
        $created = Specialization::create(['name' => 'Cardiology Test ' . Str::random(6)]);

        $response = $this->getJson('/api/allspecializations');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Specializations retrieved successfully.',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'name', 'created_at', 'updated_at'],
                ],
            ]);

        $names = array_column($response->json('data'), 'name');
        $this->assertContains($created->name, $names);
        $this->assertCount(Specialization::count(), $response->json('data'));
    }

    public function test_admin_can_view_and_edit_specializations()
    {
        $admin = $this->createAdminUser();
        $specialization = Specialization::create(['name' => 'Old Spec ' . Str::random(5)]);
        $newName = 'Updated Spec ' . Str::random(5);

        $this->actingAs($admin);

        // Index page & Livewire table render with Edit button
        $this->get('/admin/specializations')->assertStatus(200);
        Livewire::test(SpecializationTable::class)
            ->assertStatus(200)
            ->assertSee($specialization->name)
            ->assertSee('specialization-edit-btn');

        // Fetch edit payload (AJAX modal)
        $this->getJson("/admin/specializations/{$specialization->id}/edit")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $specialization->id,
                    'name' => $specialization->name,
                ],
            ]);

        // Update specialization
        $this->putJson("/admin/specializations/{$specialization->id}", [
            'name' => $newName,
        ])->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('specializations', [
            'id' => $specialization->id,
            'name' => $newName,
        ]);

        // Verify updated name immediately appears in GET /api/allspecializations
        $apiData = $this->getJson('/api/allspecializations')->assertStatus(200)->json('data');
        $this->assertContains($newName, array_column($apiData, 'name'));
    }

    public function test_admin_can_view_and_edit_services_and_cannot_delete_core_services()
    {
        $admin = $this->createAdminUser();
        $service = Service::findOrFail(Service::TELEMED_ID);
        $doctorId = Doctor::value('id');

        $this->actingAs($admin);

        // Index page & Livewire table render with Edit link
        $this->get('/admin/services')->assertStatus(200);
        Livewire::test(ServiceTable::class)
            ->assertStatus(200)
            ->assertSee($service->name)
            ->assertSee(route('services.edit', $service->id));

        // Edit page loads
        $this->get("/admin/services/{$service->id}/edit")
            ->assertStatus(200)
            ->assertSee($service->name);

        // Update service charges & description
        $updatedDescription = 'Updated online video consultation.';
        $response = $this->put("/admin/services/{$service->id}", [
            'name' => $service->name,
            'category_id' => $service->category_id,
            'charges' => '650',
            'doctors' => [$doctorId],
            'short_description' => $updatedDescription,
            'status' => 1,
        ]);

        $response->assertRedirect(route('services.index'));

        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'charges' => 650,
            'short_description' => $updatedDescription,
            'status' => 1,
        ]);

        // Core services cannot be deleted
        $this->deleteJson("/admin/services/{$service->id}")
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }
}
