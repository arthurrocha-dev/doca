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

    if [[ "$target" == "$current" ]]; then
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

deploy() {
    git checkout --quiet --detach "$1"
    compose build --quiet
    compose up -d --remove-orphans
    compose exec -T app php artisan migrate --force
    compose exec -T app php artisan optimize:clear > /dev/null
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
