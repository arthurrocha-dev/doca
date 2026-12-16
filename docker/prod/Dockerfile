# Imagem de produção da Doca (FrankenPHP + PHP 8.4). Construída no servidor
# com: docker compose -f compose.prod.yaml build

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# O tema do Filament importa CSS de dentro de vendor/.
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_pgsql intl zip bcmath pcntl opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php=Off\nopcache.enable=1\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/doca.ini"

WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/prod/Caddyfile /etc/frankenphp/Caddyfile

RUN APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= php artisan package:discover --ansi \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= php artisan filament:assets \
    && rm -f .env \
    && useradd --uid 1000 --create-home doca \
    && apt-get update && apt-get install -y --no-install-recommends libcap2-bin \
    # Escuta na 8080 sem root: tira a capability de porta baixa, o que deixa
    # o binário rodar com cap_drop: ALL.
    && setcap -r /usr/local/bin/frankenphp \
    && apt-get purge -y libcap2-bin && rm -rf /var/lib/apt/lists/* \
    && chown -R doca:doca storage bootstrap/cache /data /config

USER doca
EXPOSE 8080

# A imagem base confere a porta de administração do Caddy (2019), que fica
# desligada no nosso Caddyfile (admin off): o container aparecia sempre como
# "unhealthy". Aqui a checagem é a rota /up do próprio painel.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS -o /dev/null http://127.0.0.1:8080/up || exit 1

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
