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

    /*
    |--------------------------------------------------------------------------
    | Capacidade
    |--------------------------------------------------------------------------
    |
    | Quanto do servidor pode ser entregue aos droplets. O painel recusa criar
    | droplets que passem desses limites (o resto fica para o próprio servidor).
    |
    */

    'capacity' => [
        'memory_mb' => (int) env('DOCA_CAPACITY_MEMORY_MB', 5120),
        'disk_gb' => (int) env('DOCA_CAPACITY_DISK_GB', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Proteção do servidor
    |--------------------------------------------------------------------------
    |
    | Além de CPU e memória, cada droplet recebe limites que impedem um
    | processo descontrolado lá dentro de derrubar o servidor inteiro:
    |
    | - max_processes: teto de processos (só containers; 0 = sem limite).
    |   Segura um fork bomb ou um build que se multiplica sem parar.
    | - oom_priority: de -1000 a 1000. Positivo faz o kernel matar processos
    |   dos droplets antes dos do servidor (Doca, banco, túnel) quando a
    |   memória acaba.
    |
    | Droplets já existentes recebem os valores com: php artisan doca:proteger
    |
    */

    'protection' => [
        'max_processes' => (int) env('DOCA_DROPLET_MAX_PROCESSES', 2000),
        'oom_priority' => (int) env('DOCA_DROPLET_OOM_PRIORITY', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Acesso SSH aos droplets
    |--------------------------------------------------------------------------
    |
    | Os droplets ficam numa rede interna do servidor; o acesso é com o
    | servidor como "jump host" (ssh -J). Ex.: harvox@harvox-lab
    |
    */

    'ssh_jump_host' => env('DOCA_SSH_JUMP_HOST'),

    /*
    |--------------------------------------------------------------------------
    | Terminal web
    |--------------------------------------------------------------------------
    |
    | O painel emite um bilhete assinado (HMAC) de uso único e curta duração
    | para um droplet; o serviço "terminal" (pasta terminal/) confere o
    | bilhete e abre o shell pelo Incus. O segredo é compartilhado só entre os
    | dois (DOCA_TERMINAL_SECRET) e nunca vai para o navegador.
    |
    */

    'terminal' => [
        'secret' => env('DOCA_TERMINAL_SECRET'),
        'ticket_ttl' => (int) env('DOCA_TERMINAL_TICKET_TTL', 60),
        'path' => '/terminal/ws',
    ],

];
