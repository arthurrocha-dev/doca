#!/usr/bin/env bash
# Deploy automático da Doca. Roda pelo timer doca-deploy (a cada 2 min):
# se a tag "producao" no GitHub mudou, faz backup do banco, atualiza,
# reconstrói, migra e confere a saúde; se falhar, volta ao commit anterior.
#
# Tudo fica dentro de main(): o bash lê o arquivo inteiro antes de rodar,
# então o próprio script pode ser atualizado pelo checkout sem quebrar.

main() {
    set -euo pipefail

    local app_dir="${DOCA_DIR:-/opt/doca}"
    local tag="${DOCA_DEPLOY_TAG:-producao}"
    local backup_dir="${DOCA_BACKUP_DIR:-$HOME/doca-backups}"
    local keep_backups="${DOCA_KEEP_BACKUPS:-10}"
    local health_url="${DOCA_HEALTH_URL:-http://127.0.0.1:8080/up}"
    local tunnel_url="${DOCA_TUNNEL_READY_URL:-http://127.0.0.1:20241/ready}"

    cd "$app_dir"

    exec 9>"/tmp/doca-deploy.lock"
    if ! flock -n 9; then
        log "outro deploy em andamento; pulando"
        return 0
    fi

    # A rede do servidor às vezes deixa a conexão com o GitHub pendurada:
    # sem limite, o fetch travava e segurava o timer. Falhou, tenta na próxima.
    GIT_SSH_COMMAND="ssh -o ConnectTimeout=15 -o ServerAliveInterval=10 -o ServerAliveCountMax=3" \
        timeout 90 git fetch --quiet --force origin "refs/tags/${tag}:refs/tags/${tag}"

    local target current
    target="$(git rev-parse "refs/tags/${tag}^{commit}")"
    current="$(git rev-parse HEAD)"

    # Compara também o commit da imagem: um git pull manual muda o código
    # sem reconstruir nada, e o deploy precisa terminar o serviço.
    local running
    running="$(docker image inspect doca/app:latest --format '{{ index .Config.Labels "doca.commit" }}' 2>/dev/null || true)"

    if [[ "$target" == "$current" && "$running" == "$target" ]]; then
        ensure_tunnel "$tunnel_url"
        return 0
    fi

    # Uma versão que já falhou não é tentada de novo a cada 2 minutos:
    # espera a tag mudar (correção publicada) ou o arquivo ser apagado.
    local failed_file="${backup_dir}/.versao-que-falhou"
    if [[ -f "$failed_file" && "$(cat "$failed_file")" == "$target" ]]; then
        return 0
    fi

    log "atualizando ${current:0:7} -> ${target:0:7}"
    backup_database "$backup_dir" "$keep_backups" "${current:0:7}"

    if deploy "$target" && healthy "$health_url"; then
        rm -f "$failed_file"
        log "ok: rodando ${target:0:7}"
        # Mantém os droplets existentes com os limites de proteção atuais.
        # Não derruba o deploy: o painel já está no ar e saudável.
        compose exec -T worker php artisan doca:proteger > /dev/null ||
            log "aviso: não consegui aplicar os limites nos droplets (php artisan doca:proteger)"
        ensure_tunnel "$tunnel_url"
        return 0
    fi

    echo "$target" > "$failed_file"
    log "FALHOU em ${target:0:7}; voltando para ${current:0:7} (não tento ${target:0:7} de novo)"
    deploy "$current" || true

    if healthy "$health_url"; then
        log "voltou para ${current:0:7}. Migrations novas, se houver, continuam aplicadas; backup em ${backup_dir}"
    else
        log "ATENÇÃO: painel fora do ar mesmo após voltar. Veja: docker compose -f compose.prod.yaml logs"
    fi

    return 1
}

log() {
    echo "[doca-deploy] $*"
}

compose() {
    docker compose -f compose.prod.yaml "$@"
}

backup_database() {
    local dir="$1" keep="$2" label="$3"
    local file
    file="${dir}/doca-$(date +%Y%m%d-%H%M%S)-${label}.dump"

    mkdir -p "$dir"
    chmod 700 "$dir"

    # As variáveis $POSTGRES_* são expandidas dentro do container, não aqui.
    # shellcheck disable=SC2016
    compose exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --format=custom' > "$file"
    chmod 600 "$file"
    log "backup do banco: ${file}"

    find "$dir" -maxdepth 1 -name 'doca-*.dump' -printf '%T@ %p\n' \
        | sort -rn | tail -n "+$((keep + 1))" | cut -d' ' -f2- | xargs -r rm -f --
}

# Chamada dentro de um if, onde o set -e não vale: cada passo precisa
# interromper a função explicitamente quando falha.
deploy() {
    git checkout --quiet --detach "$1" &&
        build_images "$1" &&
        compose up -d --remove-orphans &&
        compose exec -T app php artisan migrate --force &&
        compose exec -T app php artisan optimize:clear > /dev/null
}

# Fora de um terminal, o Compose com --quiet pede confirmação para o
# network: host do build, não constrói e ainda sai com sucesso. Por isso o
# build usa --progress=plain, e cada imagem leva o commit numa etiqueta,
# conferida depois: imagem que não foi reconstruída faz o deploy falhar.
build_images() {
    local commit="$1" output image built
    output="$(mktemp)"

    if ! DOCA_COMMIT="$commit" compose build --progress=plain > "$output" 2>&1; then
        log "o build falhou:"
        tail -n 40 "$output"
        rm -f "$output"
        return 1
    fi
    rm -f "$output"

    for image in doca/app:latest doca/terminal:latest; do
        built="$(docker image inspect "$image" --format '{{ index .Config.Labels "doca.commit" }}')"
        if [[ "$built" != "$commit" ]]; then
            log "a imagem ${image} não foi reconstruída (está em ${built:-?})"
            return 1
        fi
    done
}

# O túnel da Cloudflare às vezes sobe e fica sem nenhuma conexão (a rede
# do servidor engasga na primeira tentativa) e não se recupera sozinho.
# Como o timer roda a cada 2 min, isto também funciona como vigia: se o
# túnel estiver ativo e sem conexão por 1 min, ele é reiniciado. Nunca
# derruba o deploy.
ensure_tunnel() {
    local url="$1"

    if [[ -z "$(compose ps --status running --quiet cloudflared 2>/dev/null)" ]]; then
        return 0
    fi

    if tunnel_ready "$url" 30; then
        return 0
    fi

    log "túnel da Cloudflare sem conexão há 1 min; reiniciando"
    compose restart cloudflared > /dev/null 2>&1 || true

    if tunnel_ready "$url" 30; then
        log "túnel reconectado"
    else
        log "ATENÇÃO: túnel continua sem conexão. Veja: docker compose -f compose.prod.yaml logs cloudflared"
    fi

    return 0
}

# /ready responde 200 só com pelo menos uma conexão com a Cloudflare.
tunnel_ready() {
    local url="$1" tries="$2"

    for _ in $(seq 1 "$tries"); do
        if curl -fsS -o /dev/null --max-time 5 "$url" 2>/dev/null; then
            return 0
        fi
        sleep 2
    done

    return 1
}

healthy() {
    for _ in $(seq 1 30); do
        if curl -fsS -o /dev/null "$1"; then
            return 0
        fi
        sleep 2
    done

    return 1
}

main "$@"
