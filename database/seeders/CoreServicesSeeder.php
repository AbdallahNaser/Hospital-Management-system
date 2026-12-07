<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CoreServicesSeeder extends Seeder
{
    /**
     * Safe, idempotent seeder for the four core medical services.
     * Never deletes existing services or historical appointments.
     *
     * @return void
     */
    public function run()
    {
        $coreIds = Service::CORE_SERVICE_IDS;
        $now = now();

        DB::transaction(function () use ($coreIds, $now) {
            $defaultCategoryId = DB::table('service_categories')->orderBy('id')->value('id');

            if (! $defaultCategoryId) {
                $defaultCategoryId = DB::table('service_categories')->insertGetId([
                    'name' => 'Medical Services',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach (Service::CORE_SERVICES as $id => $serviceData) {
                $existing = DB::table('services')->where('id', $id)->first();

                if ($existing) {
                    DB::table('services')
                        ->where('id', $id)
                        ->update([
                            'name' => $serviceData['name'],
                            'short_description' => $serviceData['short_description'],
                            'status' => Service::ACTIVE,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('services')->insert([
                        'id' => $id,
                        'category_id' => $defaultCategoryId,
                        'name' => $serviceData['name'],
                        'charges' => $serviceData['charges'],
                        'status' => Service::ACTIVE,
                        'short_description' => $serviceData['short_description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            DB::table('services')
                ->whereNotIn('id', $coreIds)
                ->update([
                    'status' => Service::DEACTIVE,
                    'updated_at' => $now,
                ]);

            DB::table('service_doctor')
                ->whereNotIn('service_id', $coreIds)
                ->update([
                    'activated' => 0,
                ]);

            $doctorIds = DB::table('doctors')->pluck('id');
            foreach ($doctorIds as $doctorId) {
                $existingServiceIds = DB::table('service_doctor')
                    ->where('doctor_id', $doctorId)
                    ->whereIn('service_id', $coreIds)
                    ->pluck('service_id')
                    ->all();

                foreach ($coreIds as $serviceId) {
                    if (! in_array($serviceId, $existingServiceIds, true)) {
                        DB::table('service_doctor')->insert([
                            'doctor_id' => $doctorId,
                            'service_id' => $serviceId,
                            'activated' => 1,
                            'price' => null,
                        ]);
                    }
                }
            }
        });
    }
}
