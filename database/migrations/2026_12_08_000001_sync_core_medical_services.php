<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Production-safe, idempotent synchronization of the four core medical services:
     *   1 => Telemedicine (telemed)
     *   2 => Chat Medical (chatmed)
     *   3 => Go Live      (goLive)
     *   4 => Home Medical (homemed)
     *
     * Never truncates or deletes existing service or pivot rows so historical
     * appointments and foreign keys remain intact.
     *
     * @return void
     */
    public function up()
    {
        $coreServices = [
            1 => [
                'name' => 'Telemedicine',
                'short_description' => 'Online video medical consultation.',
                'charges' => 500,
            ],
            2 => [
                'name' => 'Chat Medical',
                'short_description' => 'Text-based medical consultation.',
                'charges' => 500,
            ],
            3 => [
                'name' => 'Go Live',
                'short_description' => 'Live interactive medical session.',
                'charges' => 500,
            ],
            4 => [
                'name' => 'Home Medical',
                'short_description' => 'In-home medical visit service.',
                'charges' => 500,
            ],
        ];

        $coreIds = array_keys($coreServices);
        $now = now();

        DB::transaction(function () use ($coreServices, $coreIds, $now) {
            $defaultCategoryId = DB::table('service_categories')->orderBy('id')->value('id');

            if (! $defaultCategoryId) {
                $defaultCategoryId = DB::table('service_categories')->insertGetId([
                    'name' => 'Medical Services',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($coreServices as $id => $serviceData) {
                $existing = DB::table('services')->where('id', $id)->first();

                if ($existing) {
                    DB::table('services')
                        ->where('id', $id)
                        ->update([
                            'name' => $serviceData['name'],
                            'short_description' => $serviceData['short_description'],
                            'status' => 1,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('services')->insert([
                        'id' => $id,
                        'category_id' => $defaultCategoryId,
                        'name' => $serviceData['name'],
                        'charges' => $serviceData['charges'],
                        'status' => 1,
                        'short_description' => $serviceData['short_description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // Deactivate obsolete services without deleting them (preserves historical appointments)
            DB::table('services')
                ->whereNotIn('id', $coreIds)
                ->update([
                    'status' => 0,
                    'updated_at' => $now,
                ]);

            // Deactivate obsolete doctor-service pivots without deleting historical rows
            DB::table('service_doctor')
                ->whereNotIn('service_id', $coreIds)
                ->update([
                    'activated' => 0,
                ]);

            // Ensure every existing doctor has pivot rows for all four core services
            // without overwriting existing activated/price preferences.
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

    /**
     * Non-destructive rollback placeholder.
     * To restore previous service names/statuses on production, restore from
     * the pre-deployment database backup snapshot.
     *
     * @return void
     */
    public function down()
    {
        // Intentionally non-destructive: do not delete services or break appointments.
    }
};
