<?php

namespace App\Providers;

use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Incus\SocketIncusClient;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(IncusClient::class, function (Application $app): IncusClient {
            $config = $app['config']['doca.incus'];

            return match ($config['driver']) {
                'fake' => new FakeIncusClient(Cache::store()),
                'socket' => new SocketIncusClient(
                    socket: $config['socket'],
                    project: $config['project'],
                    storagePool: $config['storage_pool'],
                    network: $config['network'],
                    imageServer: $config['image_server'],
                    operationTimeout: $config['operation_timeout'],
                    maxProcesses: (int) config('doca.protection.max_processes'),
                    oomPriority: (int) config('doca.protection.oom_priority'),
                ),
                default => throw new InvalidArgumentException("Driver do Incus desconhecido: {$config['driver']}"),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
