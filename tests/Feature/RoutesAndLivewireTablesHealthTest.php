<?php

namespace Tests\Feature;

use App\Http\Controllers\DoctorDayController;
use App\Http\Controllers\PatientfileController;
use App\Http\Livewire\ServiceTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class RoutesAndLivewireTablesHealthTest extends TestCase
{
    use DatabaseTransactions;

    public function test_no_duplicate_route_names_exist()
    {
        $seen = [];
        $duplicates = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! $name) {
                continue;
            }

            if (isset($seen[$name])) {
                $duplicates[$name] = [$seen[$name], $route->uri()];
            } else {
                $seen[$name] = $route->uri();
            }
        }

        $this->assertEmpty($duplicates, 'Duplicate route names found: ' . json_encode($duplicates));
    }

    public function test_doctor_day_web_and_api_routes_have_distinct_names_and_intact_urls()
    {
        $this->assertStringEndsWith('/doctor-day', route('doctor-day.index'));
        $this->assertStringEndsWith('/api/doctor-day', route('api.doctor-day.index'));

        foreach (['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'] as $action) {
            $webRoute = Route::getRoutes()->getByName("doctor-day.{$action}");
            $apiRoute = Route::getRoutes()->getByName("api.doctor-day.{$action}");

            $this->assertNotNull($webRoute, "Missing web route doctor-day.{$action}");
            $this->assertNotNull($apiRoute, "Missing API route api.doctor-day.{$action}");
            $this->assertStringStartsWith('doctor-day', $webRoute->uri());
            $this->assertStringStartsWith('api/doctor-day', $apiRoute->uri());
            $this->assertSame(DoctorDayController::class, get_class($webRoute->getController()));
            $this->assertSame(DoctorDayController::class, get_class($apiRoute->getController()));
        }
    }

    public function test_patientfile_controller_web_and_api_routes_resolve_properly()
    {
        $webNames = [
            'uploadFile' => 'uploadFile',
            'files.show' => 'showFilesForAppointment',
            'file.download' => 'downloadFile',
            'displayImage' => 'displayImage',
        ];

        foreach ($webNames as $routeName => $expectedMethod) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Missing web route [{$routeName}]");
            $this->assertSame(
                PatientfileController::class . '@' . $expectedMethod,
                $route->getActionName()
            );
            $this->assertTrue(class_exists(PatientfileController::class));
            $this->assertTrue(method_exists(PatientfileController::class, $expectedMethod));
        }

        $apiUris = [
            'api/upload' => 'uploadFile',
            'api/appointmentfiles/{appointmentId}' => 'showFilesForAppointment',
            'api/download/{appointmentId}/{fileId}' => 'downloadFile',
            'api/image/{file}' => 'displayImage',
        ];

        foreach ($apiUris as $uri => $expectedMethod) {
            $matched = null;
            foreach (Route::getRoutes() as $route) {
                if ($route->uri() === $uri) {
                    $matched = $route;
                    break;
                }
            }
            $this->assertNotNull($matched, "Missing API route [{$uri}]");
            $this->assertSame(
                PatientfileController::class . '@' . $expectedMethod,
                $matched->getActionName()
            );
        }
    }

    public function test_livewire_tables_component_renders_cleanly_without_missing_components()
    {
        Livewire::test(ServiceTable::class)
            ->assertStatus(200)
            ->assertSee('Telemedicine')
            ->assertSee('Chat Medical')
            ->assertSee('Go Live')
            ->assertSee('Home Medical');
    }
}
