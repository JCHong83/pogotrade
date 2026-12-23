# Shortcuts for the Docker-based dev stack (no local PHP needed).
# Usage: make up | make artisan c="migrate" | make composer c="require x/y" | make test

BACKEND = docker compose exec backend

up:            ## Start all services
	docker compose up -d --build
down:          ## Stop all services
	docker compose down
setup:         ## First-time setup: env file, dependencies, key, migrations
	test -f backend/.env || cp backend/.env.example backend/.env
	docker compose run --rm backend composer install
	docker compose run --rm backend php artisan key:generate
	docker compose up -d
	$(BACKEND) php artisan migrate
	$(MAKE) reindex
	cd frontend && pnpm install
artisan:
	$(BACKEND) php artisan $(c)
composer:
	$(BACKEND) composer $(c)
shell:
	$(BACKEND) bash
reindex:       ## Apply search index settings and re-index all companies
	$(BACKEND) php artisan scout:sync-index-settings
	$(BACKEND) php artisan scout:import "App\\Models\\Company"
check:         ## Check database, Redis, Meilisearch, queue and email
	$(BACKEND) php artisan app:check-services
test:          ## Backend tests + frontend checks
	$(BACKEND) composer test
	cd frontend && pnpm i18n:check && pnpm typecheck
e2e:           ## Playwright end-to-end tests (needs `make up` and the frontend running)
	cd frontend && pnpm e2e

lint:          ## All linters and static analysis
	$(BACKEND) composer lint
	$(BACKEND) composer analyse
	cd frontend && pnpm lint && pnpm format:check

.PHONY: up down setup artisan composer shell reindex check test e2e lint
