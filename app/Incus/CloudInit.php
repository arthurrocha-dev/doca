<?php

namespace App\Incus;

/**
 * Monta o user-data do cloud-init: cria o usuário com sudo e as chaves SSH,
 * desliga login por senha e garante o servidor SSH instalado.
 */
final class CloudInit
{
    /**
     * Nomes de usuário que já existem nas imagens ou têm papel no sistema.
     */
    public const array RESERVED_USERNAMES = [
        'root', 'daemon', 'bin', 'sys', 'sync', 'games', 'man', 'lp', 'mail', 'news', 'uucp',
        'proxy', 'www-data', 'backup', 'list', 'irc', 'gnats', 'nobody', 'sshd', 'messagebus',
        'syslog', 'uuidd', 'tcpdump', 'landscape', 'polkitd', 'admin', 'sudo', 'adm',
    ];

    public const string USERNAME_PATTERN = '/^[a-z_][a-z0-9_-]{0,31}$/';

    /**
     * @param  list<string>  $publicKeys
     */
    public static function userData(string $hostname, string $username, array $publicKeys): string
    {
        $config = [
            'hostname' => $hostname,
            'users' => [[
                'name' => $username,
                'groups' => ['sudo'],
                'shell' => '/bin/bash',
                'sudo' => 'ALL=(ALL) NOPASSWD:ALL',
                'lock_passwd' => true,
                'ssh_authorized_keys' => array_values(array_map(
                    fn (string $key): string => SshPublicKey::parse($key)->toLine(),
                    $publicKeys,
                )),
            ]],
            'disable_root' => true,
            'ssh_pwauth' => false,
            'package_update' => true,
            'packages' => ['openssh-server'],
            'runcmd' => [['systemctl', 'enable', '--now', 'ssh']],
        ];

        // YAML é um superconjunto de JSON: dá para entregar JSON como #cloud-config
        // sem depender de um gerador de YAML.
        return "#cloud-config\n".json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }
}
