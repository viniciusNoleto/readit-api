include .env

MAKEFLAGS += --no-print-directory

COMPOSE := docker compose -f ${DOCKER_COMPOSE_FILE}
PHP := $(COMPOSE) exec php
# Container avulso da mesma imagem, sem subir dependências: o container `php` roda o Octane e não sobe sem `vendor/`.
PHP_RUN := $(COMPOSE) run --rm --no-deps -T php

define-environment:
	@echo "Using ${DOCKER_COMPOSE_FILE} file"

build: ## Executa o build de todos os containers listados no docker-compose
	@make define-environment
	@$(COMPOSE) build --no-cache

build-cache: ## Build aproveitando o cache do Docker
	@$(COMPOSE) build

up: ## Sobe todos os containers (espera os healthchecks)
	@$(COMPOSE) up -d --wait

down: ## Encerra todos os containers
	@make define-environment
	@$(COMPOSE) down

logs: ## Acompanha os logs (arquivo local; em produção, com LOG_STACK=stderr, use `make logs-docker`)
	@$(PHP) tail -f storage/logs/laravel.log

logs-docker: ## Acompanha os logs dos containers (stdout/stderr: API/Octane, nginx, fila, Reverb, scheduler)
	@$(COMPOSE) logs -f --tail=200 php nginx queue reverb scheduler

key-generate: ## Gera a APP_KEY
	@$(PHP) php artisan key:generate

refresh:
	@make composer-dump
	@make clear

lib ?=
composer-require: ## Instala uma nova lib utilizando o composer. Ex.: make composer-require lib=vendor/pacote
ifdef lib
	@$(PHP) composer require $(lib)
else
	@echo "Informe o nome da lib a ser instalada"
endif

composer-install: ## Executa o composer install (em container avulso: funciona com a API fora do ar)
	@$(PHP_RUN) composer install --no-interaction

composer-install-production: ## composer install sem dependências de desenvolvimento (em container avulso)
	@$(PHP_RUN) composer install --no-interaction --no-dev --optimize-autoloader

composer-update: ## Executa o composer update
	@$(PHP) composer update --no-interaction

composer-dump: ## Executa o composer dump
	@$(PHP) composer dump --no-interaction

delete-vendor: ## Remove a pasta vendor
	@$(PHP) rm -Rf vendor

migrate: ## Executa as migrations do Postgres e do Neo4j (database/graph/*.cypher)
	@$(PHP) php artisan migrate --force
	@$(PHP) php artisan graph:migrate

migrate-fresh: ## Recria os dois bancos do zero (apaga todos os dados; recusa em produção)
	@$(PHP) php artisan migrate:fresh
	@$(PHP) php artisan graph:fresh

clear: ## Limpa todos os caches do Laravel
	@$(PHP) php artisan optimize:clear

db-seed: ## Executa os seeders: cria a conta admin obrigatória a partir de SEED_ADMIN_* (falha sem elas; idempotente)
	@$(PHP) php artisan db:seed --force

db-seed-demo: ## Dados de demonstração: leitores (senha secret123), livros, avaliações e uma conversa (nunca em produção)
	@$(PHP) php artisan db:seed --class=DemoSeeder

db-seed-catalog: ## Catálogo de teste (~100 livros com capa; só cria os que faltam e preenche capas vazias, nunca em produção)
	@$(PHP) php artisan db:seed --class=CatalogSeeder

recreate-testing-database: ## Recria os bancos usados pelos testes (Postgres _testing e o Neo4j de testes)
	@$(COMPOSE) exec pgsql psql -U "${DB_USERNAME}" -d "${DB_DATABASE}" -c "DROP DATABASE IF EXISTS ${DB_DATABASE}_testing;"
	@$(COMPOSE) exec pgsql psql -U "${DB_USERNAME}" -d "${DB_DATABASE}" -c "CREATE DATABASE ${DB_DATABASE}_testing;"
	@$(COMPOSE) restart neo4j-testing

in: ## Lista todos os containers levantados para o usuário escolher um e entrar
	@bash scripts/in.sh

reload: ## Recarrega os workers do Octane (código novo; a API mantém o código em memória) e reinicia a fila
	@$(PHP) php artisan octane:reload
	@$(PHP) php artisan queue:restart

shell: ## Abre um shell no container do PHP
	@$(COMPOSE) exec -it php bash

tinker: ## Abre o Tinker (REPL do Laravel) no container do PHP
	@$(COMPOSE) exec -it php php artisan tinker

TEST ?=
test: ## Roda os testes (Pest: Unit, Feature e Concurrency). Ex.: make test TEST="--filter=topics"
	@$(PHP) php artisan config:clear --ansi
	@$(PHP) ./vendor/bin/pest $(TEST)

test-coverage: ## Testes com cobertura de linhas (mínimo 95%, como no CI). Precisa da imagem local com pcov: make build-cache
	@$(PHP) composer test-coverage

lint: ## Confere o estilo (Pint, regras em pint.json)
	@$(PHP) ./vendor/bin/pint --test

lint-scripts: ## Confere os scripts de operação (shellcheck, numa imagem fixa)
	@docker run --rm -v "$(CURDIR)/scripts":/s -w /s koalaman/shellcheck:v0.10.0 -x -e SC1091 $$(cd scripts && ls *.sh)

lint-fix: ## Corrige o estilo (Pint)
	@$(PHP) ./vendor/bin/pint

analyse: ## Análise estática (Larastan, phpstan.neon)
	@$(PHP) ./vendor/bin/phpstan analyse --memory-limit=1G

audit: ## Vulnerabilidades conhecidas nas dependências
	@$(PHP) composer audit --locked

ci: ## Tudo o que o CI roda: lint, análise estática, auditoria e testes
	@make lint
	@make analyse
	@make audit
	@make test

cache: ## Realiza a criação de cache
	@$(PHP) php artisan config:cache
	@$(PHP) php artisan route:cache

restart: ## Restarta todos os containers em execução
	@make down
	@make up
	@make refresh

check-admin-env: ## Confere SEED_ADMIN_* antes de instalar (a instalação cria a conta admin obrigatória)
	@test -n "$(SEED_ADMIN_NAME)" -a -n "$(SEED_ADMIN_EMAIL)" -a -n "$(SEED_ADMIN_PASSWORD)" || { echo "Defina SEED_ADMIN_NAME, SEED_ADMIN_EMAIL e SEED_ADMIN_PASSWORD no .env: a instalação cria a conta admin."; exit 1; }

install: ## Instala a aplicação para desenvolvimento (inclui dependências de dev)
	@echo "${APP_NAME}"
	@make check-admin-env
	@make build
	@make composer-install
	@make up
	@make key-generate
	@make migrate
	@make db-seed
	@echo "Instalação concluída! API em http://localhost:${NGINX_PORT}"

install-production: ## Primeiro deploy num servidor (sem dependências de dev; não sobrescreve APP_KEY)
	@echo "${APP_NAME} — primeira instalação"
	@make check-admin-env
	@make define-environment
	@make build
	@make composer-install-production
	@make up
	@grep -q '^APP_KEY=base64:' .env || $(PHP) php artisan key:generate --force
	@make migrate
	@make db-seed
	@make cache
	@echo "Instalação concluída."

# Operação (deploy): a lógica fica em scripts/*.sh; aqui só a interface.
# Os scripts recebem a configuração do .env por estas variáveis de ambiente.
# DEPLOY_BRANCH: branch que o deploy acompanha. DEPLOY_REMOTE: remoto que recebe as tags deploy-*.
DEPLOY_BRANCH ?= main
DEPLOY_REMOTE ?= origin
export DOCKER_COMPOSE_FILE DB_USERNAME DB_DATABASE DEPLOY_BRANCH DEPLOY_REMOTE

REF ?=

deploy: ## Atualiza um servidor já instalado (manutenção → código → migrations → restart → tag). Ex.: make deploy | make deploy REF=deploy-20261201-120000
	@bash scripts/deploy.sh $(REF)

up-app: ## Tira a API do modo manutenção (sem deploy)
	@$(PHP) php artisan up
