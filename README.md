# Doca

Painel web, no estilo DigitalOcean, para criar e administrar VPSs ("droplets") num servidor de casa, usando o [Incus](https://linuxcontainers.org/incus/): containers e VMs KVM, imagens com cloud-init, snapshots e uma rede interna isolada.

- O painel fala com o Incus **só pelo socket unix local**. A API do Incus nunca vai para a rede.
- O painel escuta **só em 127.0.0.1** do servidor. O acesso é por túnel SSH.
- Login com **MFA obrigatório**.
- Os droplets ficam numa bridge com NAT (`incusbr0`). Eles **não alcançam a rede de casa** e não recebem IPv6 público.
- Só o worker da fila, o agendador e o serviço de terminal acessam o socket do Incus. O processo web apenas registra pedidos na fila.
- **Terminal no navegador**: abre um shell no droplet como o usuário dele (com `sudo` disponível), usando um bilhete assinado de uso único que vale 60 segundos e só para aquele droplet. Cada sessão fica registrada.

Stack: Laravel 13, Filament 5, PostgreSQL, PHPUnit e Pint. Em desenvolvimento roda no Sail; em produção, no Docker com FrankenPHP e PHP 8.4.

---

## Desenvolvimento (nesta máquina, com o Incus simulado)

```bash
vendor/bin/sail up -d
vendor/bin/sail artisan migrate --seed      # catálogo + dados de demonstração
vendor/bin/sail artisan make:filament-user  # sua conta (a senha é escolhida no terminal)
vendor/bin/sail composer run dev            # servidor, fila e Vite
```

O painel abre em <http://localhost:8082/admin>. Com `DOCA_INCUS_DRIVER=fake`, o Incus é simulado no cache e nada de verdade é criado.

Testes e formatação:

```bash
vendor/bin/sail artisan test
vendor/bin/sail bin pint
```

### Seeds

| Seeder | O que faz | Quando roda |
|---|---|---|
| `CatalogSeeder` | 4 tamanhos (Mínimo 512 MB a Grande 4 GB) e 4 imagens (Ubuntu 24.04/22.04, Debian 13/12) | Sempre (`db:seed`) |
| `DemoSeeder` | 2 chaves SSH de demonstração e 4 droplets (ligados, desligado, com erro), com snapshots | Só no ambiente local **e** com o Incus simulado; ele se recusa a rodar contra o Incus real |

Os dois podem ser rodados mais de uma vez sem duplicar dados. Nenhum seeder cria usuário: contas são criadas só com `make:filament-user`.

---

## Instalação no servidor (Ubuntu 24.04)

Rode tudo **no servidor**, como seu usuário com sudo. Antes de começar, confira o espaço livre do LVM com `sudo vgs`. Se não sobrar espaço, o pool do Incus fica num arquivo btrfs, que é o que o preseed configura.

### 1. Incus (repositório Zabbly, versão LTS 6.0)

```bash
sudo apt install -y curl btrfs-progs nftables
sudo mkdir -p /etc/apt/keyrings
sudo curl -fsSL https://pkgs.zabbly.com/key.asc -o /etc/apt/keyrings/zabbly.asc
sudo sh -c 'cat > /etc/apt/sources.list.d/zabbly-incus-lts-6.0.sources <<EOF
Enabled: yes
Types: deb
URIs: https://pkgs.zabbly.com/incus/lts-6.0
Suites: $(. /etc/os-release && echo ${VERSION_CODENAME})
Components: main
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/zabbly.asc
EOF'
sudo apt update && sudo apt install -y incus
```

Não coloque seu usuário no grupo `incus-admin`. Use `sudo incus …` quando precisar operar à mão.

### 2. Levar o código para o servidor

Rode **nesta máquina** (o repositório não tem remote):

```bash
git archive --format=tar main | ssh harvox@harvox-lab 'mkdir -p ~/doca && tar -x -C ~/doca'
```

### 3. Rede e armazenamento do Incus

Ajuste o `size` em `docker/host/incus-preseed.yaml` se quiser e rode:

```bash
cd ~/doca
sudo incus admin init --preseed < docker/host/incus-preseed.yaml
sudo incus network show incusbr0   # confira: ipv4 10.98.0.1/24 e ipv6.address none
```

### 4. Firewall: isolar os droplets e fechar o IPv6

```bash
sudo mkdir -p /etc/doca
sudo cp docker/host/firewall.nft /etc/doca/firewall.nft
sudo cp docker/host/doca-firewall.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now doca-firewall
sudo nft list table inet doca
```

O que o firewall faz:

- Os droplets só alcançam a internet. A rede de casa (`192.168.0.0/16`), as redes do Docker e qualquer outra faixa privada ficam bloqueadas.
- Os droplets só falam com o servidor para DHCP e DNS.
- Ninguém de fora abre conexão com os droplets.
- Nada entra no servidor por IPv6 vindo de fora.
- O serviço também libera a `incusbr0` na cadeia `DOCKER-USER`. Sem isso, o Docker cortaria a internet dos droplets.

⚠️ O Docker publica portas passando por cima do firewall de entrada. Confira com `docker ps` se algum container expõe porta em `0.0.0.0` sem necessidade.

### 5. SSH só com chave

Primeiro confirme que você entra com chave. Depois rode:

```bash
echo 'PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no' | sudo tee /etc/ssh/sshd_config.d/10-doca.conf
sudo sshd -t && sudo systemctl reload ssh
```

### 6. Painel

```bash
cd ~/doca
cp .env.prod.example .env
chmod 600 .env
# Preencha no .env:
#   DB_PASSWORD          -> openssl rand -hex 24
#   INCUS_ADMIN_GID      -> getent group incus-admin | cut -d: -f3
#   DOCA_SSH_JUMP_HOST   -> harvox@harvox-lab
#   DOCA_TERMINAL_SECRET -> openssl rand -hex 32
nano .env

docker compose -f compose.prod.yaml build
docker compose -f compose.prod.yaml run --rm app php artisan key:generate --show
#   copie a chave gerada para APP_KEY no .env
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec app php artisan migrate --force
docker compose -f compose.prod.yaml exec app php artisan db:seed --force
docker compose -f compose.prod.yaml exec app php artisan make:filament-user
```

### 7. Acessar

Rode **nesta máquina**:

```bash
ssh -L 8080:localhost:8080 harvox@harvox-lab
```

Depois abra <http://localhost:8080/admin>. No primeiro login, configure o MFA. Para entrar num droplet, o painel mostra o comando pronto, por exemplo `ssh -J harvox@harvox-lab arthur@10.98.0.10`.

### Atualizar

Repita o passo 2 (ou `git pull`, se clonou) e depois rode:

```bash
grep -q '^DOCA_TERMINAL_SECRET=.\+' .env || echo "DOCA_TERMINAL_SECRET=$(openssl rand -hex 32)" >> .env
docker compose -f compose.prod.yaml build
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec app php artisan migrate --force
```

---

## Publicar pela Cloudflare (painel e droplets)

O servidor abre uma conexão **de saída** para a Cloudflare, o Cloudflare Tunnel, e a Cloudflare entrega o tráfego por ela. Assim, nenhuma porta é aberta no roteador e o IP de casa não aparece no DNS.

```
navegador → Cloudflare (HTTPS + Access) ⇠ túnel ⇠ cloudflared no servidor → 127.0.0.1:8080 (painel)
                                                                          → 10.98.0.x (droplets)
```

1. **Crie o túnel** em Zero Trust > Networks > Tunnels > *Create a tunnel* > Cloudflared, com o nome `doca`. Copie só o **token**, o texto longo depois de `--token`, e não rode o comando de instalação que a Cloudflare mostra.
2. **Rotas do túnel** (*Public hostnames*):
   - `doca.seudominio.com` → `HTTP` `localhost:8080`;
   - para cada droplet publicado, `nome.seudominio.com` → `HTTP` `10.98.0.X:PORTA`.
3. **Proteja o painel com o Access:** em Zero Trust > Access > Applications > *Self-hosted*, use o domínio `doca.seudominio.com` e uma política *Allow* com os e-mails liberados. O método de login é *One-time PIN*. Faça isso **antes** de ativar o túnel.
4. **No servidor**, no `.env`:
   ```
   APP_URL=https://doca.seudominio.com
   SESSION_SECURE_COOKIE=true
   TERMINAL_ALLOWED_ORIGINS=https://doca.seudominio.com,http://localhost:8080,http://127.0.0.1:8080
   COMPOSE_PROFILES=cloudflare
   CLOUDFLARE_TUNNEL_TOKEN=<token>
   ```
   Depois rode `docker compose -f compose.prod.yaml up -d`.

O `cloudflared` roda na rede do próprio servidor. Assim ele alcança os droplets, o que o firewall não deixa os containers do Docker fazerem. Ele roda sem permissões extras e com o sistema de arquivos só de leitura. O túnel SSH continua funcionando como alternativa.

## Deploy automático

O servidor não aceita conexões de fora, então o GitHub não acessa o servidor. O servidor é que busca as atualizações:

```
push na main → GitHub Actions (Pint + testes) → passou? move a tag "producao"
                                                        ↓
servidor (timer a cada 2 min) → a tag mudou? → backup do banco → build → up → migrate → /up saudável?
                                                                              ↓ não
                                                                  volta para a versão anterior
```

- **Só código que passou nos testes chega à produção.** A tag `producao` só anda quando o CI passa.
- **O servidor não ganha credenciais novas.** Ele usa a deploy key só de leitura.
- **Antes de cada atualização, um backup do banco** vai para `~/doca-backups` (ficam os 10 últimos). Para restaurar: `docker compose -f compose.prod.yaml exec -T pgsql pg_restore -U doca -d doca --clean < ARQUIVO.dump`.
- **Se a versão nova não subir saudável**, o servidor volta para a anterior e não tenta de novo até a tag mudar.
- **Para voltar a uma versão antiga de propósito**: `git tag -f producao <commit> && git push -f origin producao`.

Instalação no servidor (uma vez):

```bash
sudo cp /opt/doca/docker/host/doca-deploy.service /opt/doca/docker/host/doca-deploy.timer /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now doca-deploy.timer
systemctl list-timers doca-deploy.timer
journalctl -u doca-deploy -f        # acompanhar os deploys
```

O serviço roda como `harvox` em `/opt/doca`. Se o seu usuário ou a pasta forem outros, ajuste `User=` e `WorkingDirectory=` em `doca-deploy.service`.

## Terminal web

O botão **Terminal** aparece nos droplets ligados. Como funciona:

```
navegador (xterm.js) ⇄ /terminal/ws (FrankenPHP) ⇄ serviço terminal ⇄ socket do Incus (exec "su -l usuario")
```

- Antes de cada conexão, o painel, com você logado e com MFA, emite um bilhete assinado com `DOCA_TERMINAL_SECRET`. O bilhete serve **para um droplet**, **uma única vez**, por **60 segundos**. O serviço `terminal` recusa qualquer conexão sem bilhete válido ou vinda de outro site (o `Origin` é conferido).
- O serviço não recebe o `.env` inteiro: só o segredo dos bilhetes. Ele não publica porta e roda com o sistema de arquivos somente leitura, sem capabilities.
- Uma sessão parada por 30 minutos é encerrada. As sessões abertas ficam na tabela `terminal_sessions` (quem, qual droplet, quando e de onde).
- O código do serviço está em `terminal/`. Para testar: `cd terminal && npm install && npm test`.

## Decisões de segurança

- **Raio de uma invasão.** Quem acessa o socket do Incus controla o servidor. Por isso o socket só é montado no worker e no agendador, o painel não sai do `127.0.0.1` e o acesso é por SSH com MFA no login. Uma invasão do painel compromete o servidor, mas não a rede de casa: o firewall bloqueia os droplets, e o servidor não expõe serviços.
- **Proteção extra recomendada.** Ligue o servidor na **rede de convidados** do roteador, com isolamento entre clientes. Isso separa o servidor do resto da casa também fisicamente.
- **IP de casa.** Nada é publicado na internet. Quando chegar a hora de publicar, use o Cloudflare Tunnel, que faz uma conexão de saída e não expõe o IP.
- **Capacidade.** `DOCA_CAPACITY_MEMORY_MB` e `DOCA_CAPACITY_DISK_GB` limitam quanto o painel entrega aos droplets e deixam memória para o próprio servidor, que tem 7,5 GB.
- **Proteção do servidor.** Cada droplet recebe também um teto de processos (`DOCA_DROPLET_MAX_PROCESSES`, só containers) e prioridade no OOM (`DOCA_DROPLET_OOM_PRIORITY`): se a memória acabar, o kernel mata processos dos droplets antes da Doca, do banco e do túnel. Droplets já existentes recebem os valores com `php artisan doca:proteger`, que o deploy automático também roda.
