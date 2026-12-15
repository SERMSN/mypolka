<?php

namespace App\Providers;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS in production
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Where Laravel should send guests and already-authenticated users.
        Authenticate::redirectUsing(fn () => route('login'));
        RedirectIfAuthenticated::redirectUsing(fn () => route('dashboard'));

        // Blade component aliases for the feature modules shipped with this template.
        // Some upstream aliases point at Pro-only directories, so only register
        // paths that actually exist in this installation.
        $componentPaths = [
            'dashboard' => 'main/dashboard',
            'finance' => 'main/dashboard/finance',
            'hr' => 'main/dashboard/hr',
            'logistics' => 'main/dashboard/logistics',
            'sales' => 'main/dashboard/sales',
            'ai-dashboard' => 'main/dashboard/ai',
            'ai' => 'main/ai-assistant',
            'ecommerce' => 'main/e-commerce',
            'form' => 'main/forms',
            'profile' => 'main/profile',
            'tables' => 'main/tables',
            'task' => 'main/task',
            'faq' => 'main/pages/faq',
            'file-manager' => 'main/pages/file-manager',
            'pricing' => 'main/pages/pricing-tables',
            'integration' => 'main/pages/integrations',
        ];

        foreach ($componentPaths as $alias => $relativePath) {
            $path = resource_path('views/components/'.$relativePath);

            if (is_dir($path)) {
                Blade::anonymousComponentPath($path, $alias);
            }
        }
    }
}
