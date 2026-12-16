<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Incus
    |--------------------------------------------------------------------------
    |
    | "fake" simula o Incus em memória/cache (desenvolvimento e testes).
    | "socket" fala com o Incus de verdade pelo socket unix local: a API do
    | Incus nunca é exposta na rede.
    |
    */

    'incus' => [
        'driver' => env('DOCA_INCUS_DRIVER', 'fake'),
        'socket' => env('DOCA_INCUS_SOCKET', '/var/lib/incus/unix.socket'),
        'project' => env('DOCA_INCUS_PROJECT', 'default'),
        'storage_pool' => env('DOCA_INCUS_STORAGE_POOL', 'default'),
        'network' => env('DOCA_INCUS_NETWORK', 'incusbr0'),
        'image_server' => env('DOCA_INCUS_IMAGE_SERVER', 'https://images.linuxcontainers.org'),
        // Tempo máximo (s) esperando uma operação assíncrona do Incus terminar.
        'operation_timeout' => (int) env('DOCA_INCUS_OPERATION_TIMEOUT', 600),
        // Tempo máximo (s) esperando o droplet receber IP depois de ligar.
        'ip_wait_seconds' => (int) env('DOCA_INCUS_IP_WAIT_SECONDS', 60),
    ],

];
