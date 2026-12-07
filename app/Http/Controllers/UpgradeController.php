<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Artisan;

class UpgradeController extends Controller
{
    public function upgradeToV3()
    {
        Artisan::call('db:seed', ['--class' => 'DefaultPaymentGatewaySeeder']);
    }

    public function upgradeDatabase()
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    public function langJs()
    {
        Artisan::call('lang:js');
    }
}
