#!/usr/bin/env bash
# Funções comuns dos scripts de operação. Carregado com `source`, nunca executado sozinho.
# As variáveis (DOCKER_COMPOSE_FILE, DB_*, DEPLOY_*) vêm do Makefile, que lê o `.env`.

set -euo pipefail

: "${DOCKER_COMPOSE_FILE:?defina DOCKER_COMPOSE_FILE no .env}"
: "${DB_USERNAME:?defina DB_USERNAME no .env}"
: "${DB_DATABASE:?defina DB_DATABASE no .env}"

compose() { docker compose -f "$DOCKER_COMPOSE_FILE" "$@"; }

# Comando no container do PHP (sem TTY: funciona em cron e em pipe).
php_exec() { compose exec -T php "$@"; }

artisan() { php_exec php artisan "$@"; }

fail() { echo "$*" >&2; exit 1; }
