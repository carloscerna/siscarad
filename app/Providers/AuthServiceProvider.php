<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    public function boot()
    {
        $this->registerPolicies();

        // Pase libre global para el rol Super Admin o el correo maestro
        Gate::before(function ($user, $ability) {
            if ($user->hasRole('Super Admin') || $user->email === 'carlos.w.cerna@gmail.com') {
                return true;
            }
            return null; // Permite que Spatie evalúe normalmente a los demás usuarios
        });
    }
}