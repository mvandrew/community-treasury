# ═══════════════════════════════════════════════════════════════════════════════
# Makefile for Laravel Sail Environment
# ═══════════════════════════════════════════════════════════════════════════════

SAIL = ./vendor/bin/sail
VITE_PORT ?= 5173

# ── Docker image (production, GHCR) — эталон: .github/workflows/docker-release.yml ──
# Единый источник реестра/владельца — корневой .env (DRY с корневым Makefile).
# -include молчит, если файла нет, поэтому Makefile работает и standalone.
-include ../../.env

DOCKER_REGISTRY ?= ghcr.io
DOCKER_USER     ?= mvandrew
IMAGE_NAME      ?= msav-sites/backend
IMAGE           := $(DOCKER_REGISTRY)/$(DOCKER_USER)/$(IMAGE_NAME)

# linux/amd64 — как в CI (single-platform). На arm64-хосте собирается через эмуляцию
# (QEMU/binfmt — идут в комплекте Docker Desktop). Override: make docker-build PLATFORM=...
PLATFORM ?= linux/amd64

# Неизменяемый per-commit тег (совпадает с metadata-action type=sha,prefix=sha-, 7 симв.)
GIT_SHA := $(shell git rev-parse --short=7 HEAD 2>/dev/null)
GIT_REF := $(shell git rev-parse HEAD 2>/dev/null)
SHA_TAG := sha-$(GIT_SHA)

# Опциональный semver-тег (без ведущей v, как metadata-action): make docker-release VERSION=1.2.3
VERSION ?=

# Default target
.DEFAULT_GOAL := help

# ═══════════════════════════════════════════════════════════════════════════════
# Help
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: help
help: ## Show this help
	@echo ""
	@echo "Laravel Sail Management Commands"
	@echo "================================="
	@echo ""
	@echo "Container Management:"
	@echo "  make up              Start all containers (detached)"
	@echo "  make down            Stop all containers"
	@echo "  make restart         Restart all containers"
	@echo "  make status          Show container status"
	@echo "  make ps              Alias for status"
	@echo ""
	@echo "Logs & Shell:"
	@echo "  make logs            Show logs (follow mode)"
	@echo "  make logs-app        Show Laravel app logs only"
	@echo "  make shell           Open bash in Laravel container"
	@echo "  make shell-mysql     Open MySQL CLI"
	@echo "  make shell-redis     Open Redis CLI"
	@echo ""
	@echo "Artisan Commands:"
	@echo "  make artisan args=.. Run artisan command"
	@echo "  make tinker          Open Laravel Tinker"
	@echo "  make routes          List all routes"
	@echo "  make wayfinder       Generate Wayfinder TypeScript routes"
	@echo "  make docs            Analyze + export API docs"
	@echo "  make docs-analyze    Check API docs for errors"
	@echo "  make docs-export     Export OpenAPI spec to api.json"
	@echo ""
	@echo "Database:"
	@echo "  make migrate         Run migrations"
	@echo "  make migrate-fresh   Fresh migrations with seed"
	@echo "  make rollback        Rollback last migration"
	@echo "  make seed            Run database seeders"
	@echo ""
	@echo "Database Backup / Restore (dev):"
	@echo "  make db-backup        Dump dev DB to backups/db/dev/ + rotate"
	@echo "  make db-restore file= Restore dev DB from a dump"
	@echo "  make db-refresh       Load latest prod dump into dev (full mirror + prod files)"
	@echo "  make db-refresh file= Load a specific prod dump into dev"
	@echo "  make db-refresh-safe  Same as db-refresh but scrub PII + Bitrix24 webhook"
	@echo ""
	@echo "Storage Backup / Restore (dev, attached files):"
	@echo "  make storage-backup        Snapshot dev storage to backups/storage/dev/ + rotate"
	@echo "  make storage-backup-list   List dev storage tarballs with sizes"
	@echo "  make storage-restore file= Restore dev storage from a tarball (file=latest for newest)"
	@echo ""
	@echo "Docker Image (GHCR, prod):"
	@echo "  make docker-login    Login to GHCR (needs GHCR_PAT env var)"
	@echo "  make docker-build    Build prod image locally like CI (buildx, linux/amd64)"
	@echo "  make docker-push     Push built tags (latest + sha-<commit>) to GHCR"
	@echo "  make docker-release  Build + push in one step (exact CI equivalent)"
	@echo "                       Optional: VERSION=1.2.3, PLATFORM=linux/arm64"
	@echo ""
	@echo "Queue Management:"
	@echo "  make queue-work q=.. Start worker for specific queue"
	@echo "  make queue-work-all  Start worker for all queues"
	@echo "  make queue-status    Show pending jobs count"
	@echo "  make queue-failed    List failed jobs"
	@echo "  make queue-retry id= Retry specific failed job"
	@echo "  make queue-retry-all Retry all failed jobs"
	@echo "  make queue-flush     Delete all failed jobs"
	@echo ""
	@echo "Testing & Quality:"
	@echo "  make test            Run PHPUnit tests"
	@echo "  make test-filter f=. Run specific test"
	@echo "  make pint            Run Laravel Pint (code style)"
	@echo ""
	@echo "Composer:"
	@echo "  make composer args=. Run composer command"
	@echo "  make composer-install Install dependencies"
	@echo "  make composer-update  Update dependencies"
	@echo ""
	@echo "NPM & Assets:"
	@echo "  make npm args=..     Run npm command"
	@echo "  make npm-install     Install npm dependencies"
	@echo "  make dev             Start Vite dev server"
	@echo "  make build           Build assets for production"
	@echo ""
	@echo "Dev Server:"
	@echo "  make dev-status      Show Vite dev server status"
	@echo "  make kill-dev        Kill stuck Vite dev server"
	@echo ""
	@echo "NPM Updates:"
	@echo "  make ncu-check       Show available updates (dry-run)"
	@echo "  make ncu-update      Update + install + verify"
	@echo "  make ncu-verify      Run verification only (tsc, eslint, build)"
	@echo ""
	@echo "Setup & Cleanup:"
	@echo "  make install         Full install (composer + npm)"
	@echo "  make fresh           Fresh install with migrations"
	@echo "  make clean           Stop containers (keep node_modules volume)"
	@echo "  make clean-all       Stop containers + remove node_modules volume"
	@echo ""

# ═══════════════════════════════════════════════════════════════════════════════
# Container Management
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: up
up: ## Start all containers in detached mode
	$(SAIL) up -d

.PHONY: down
down: ## Stop all containers
	$(SAIL) down

.PHONY: restart
restart: ## Restart all containers
	$(SAIL) restart

.PHONY: status
status: ## Show container status
	$(SAIL) ps

.PHONY: ps
ps: status ## Alias for status

# ═══════════════════════════════════════════════════════════════════════════════
# Logs & Shell
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: logs
logs: ## Show logs in follow mode
	$(SAIL) logs -f

.PHONY: logs-app
logs-app: ## Show Laravel app logs only
	$(SAIL) logs -f laravel.test

.PHONY: shell
shell: ## Open bash shell in Laravel container
	$(SAIL) shell

.PHONY: shell-mysql
shell-mysql: ## Open MySQL CLI
	$(SAIL) mysql

.PHONY: shell-redis
shell-redis: ## Open Redis CLI
	$(SAIL) redis

# ═══════════════════════════════════════════════════════════════════════════════
# Artisan Commands
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: artisan
artisan: ## Run artisan command (usage: make artisan args="migrate:status")
	$(SAIL) artisan $(args)

.PHONY: tinker
tinker: ## Open Laravel Tinker REPL
	$(SAIL) artisan tinker

.PHONY: routes
routes: ## List all registered routes
	$(SAIL) artisan route:list

.PHONY: wayfinder
wayfinder: ## Generate Wayfinder TypeScript definitions with form support
	$(SAIL) artisan wayfinder:generate --with-form

.PHONY: docs
docs: ## Analyze API docs for errors and export OpenAPI spec
	$(SAIL) artisan scramble:analyze
	$(SAIL) artisan scramble:export

.PHONY: docs-analyze
docs-analyze: ## Check API documentation for errors
	$(SAIL) artisan scramble:analyze

.PHONY: docs-export
docs-export: ## Export OpenAPI specification to api.json
	$(SAIL) artisan scramble:export

# ═══════════════════════════════════════════════════════════════════════════════
# Database
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: migrate
migrate: ## Run database migrations
	$(SAIL) artisan migrate

.PHONY: migrate-fresh
migrate-fresh: ## Drop all tables and re-run migrations with seed
	$(SAIL) artisan migrate:fresh --seed

.PHONY: rollback
rollback: ## Rollback the last database migration
	$(SAIL) artisan migrate:rollback

.PHONY: seed
seed: ## Run database seeders
	$(SAIL) artisan db:seed

# ═══════════════════════════════════════════════════════════════════════════════
# Queue Management
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: queue-work
queue-work: ## Start queue worker (usage: make queue-work q="integrations")
	$(SAIL) artisan queue:work --queue=$(q)

.PHONY: queue-work-all
queue-work-all: ## Start worker for all queues (default + integrations)
	$(SAIL) artisan queue:work --queue=default,integrations

.PHONY: queue-status
queue-status: ## Show pending jobs count by queue
	$(SAIL) artisan queue:monitor default,integrations

.PHONY: queue-failed
queue-failed: ## List all failed jobs
	$(SAIL) artisan queue:failed

.PHONY: queue-retry
queue-retry: ## Retry failed job (usage: make queue-retry id="uuid")
	$(SAIL) artisan queue:retry $(id)

.PHONY: queue-retry-all
queue-retry-all: ## Retry all failed jobs
	$(SAIL) artisan queue:retry all

.PHONY: queue-flush
queue-flush: ## Delete all failed jobs
	$(SAIL) artisan queue:flush

# ═══════════════════════════════════════════════════════════════════════════════
# Testing & Code Quality
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: test
test: ## Run PHPUnit tests
	$(SAIL) artisan test

.PHONY: test-filter
test-filter: ## Run specific test (usage: make test-filter f="testName")
	$(SAIL) artisan test --filter=$(f)

.PHONY: pint
pint: ## Run Laravel Pint code style fixer
	$(SAIL) exec laravel.test ./vendor/bin/pint --dirty

# ═══════════════════════════════════════════════════════════════════════════════
# Composer
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: composer
composer: ## Run composer command (usage: make composer args="require package/name")
	$(SAIL) composer $(args)

.PHONY: composer-install
composer-install: ## Install composer dependencies
	$(SAIL) composer install

.PHONY: composer-update
composer-update: ## Update composer dependencies
	$(SAIL) composer update

# ═══════════════════════════════════════════════════════════════════════════════
# NPM & Assets
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: npm
npm: ## Run npm command (usage: make npm args="install package")
	$(SAIL) npm $(args)

.PHONY: npm-install
npm-install: ## Install npm dependencies
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	$(SAIL) npm install

.PHONY: dev
dev: ## Start Vite development server
	@$(SAIL) exec -T laravel.test test -d node_modules/vite 2>/dev/null || $(MAKE) npm-install
	$(SAIL) npm run dev

.PHONY: build
build: ## Build assets for production
	$(SAIL) npm run build

# ═══════════════════════════════════════════════════════════════════════════════
# Dev Server Management
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: dev-status
dev-status: ## Show Vite dev server status (container + port)
	@echo "=== Vite in container ==="
	@$(SAIL) exec laravel.test pgrep -af "node.*vite" 2>/dev/null || echo "  not running"
	@echo ""
	@echo "=== Port $(VITE_PORT) on host ==="
	@lsof -nP -i:$(VITE_PORT) 2>/dev/null | head -5 || echo "  free"

.PHONY: kill-dev
kill-dev: ## Kill stuck Vite dev server in container
	@$(SAIL) exec laravel.test pkill -f "node.*vite" 2>/dev/null \
		&& echo "Vite process killed" \
		|| echo "No Vite process found in container"

# ═══════════════════════════════════════════════════════════════════════════════
# NPM Updates (ncu)
# ═══════════════════════════════════════════════════════════════════════════════

NCU_FLAGS ?=

.PHONY: ncu-check
ncu-check: ## Show available npm updates (dry-run, no changes)
	@command -v ncu >/dev/null 2>&1 || { echo "Error: ncu not found. Install: npm install -g npm-check-updates"; exit 1; }
	ncu $(NCU_FLAGS)

.PHONY: ncu-update
ncu-update: ## Update packages + install (container+host) + verify
	@command -v ncu >/dev/null 2>&1 || { echo "Error: ncu not found. Install: npm install -g npm-check-updates"; exit 1; }
	@echo "=== Updating package.json (host, ncu -u) ==="
	ncu -u $(NCU_FLAGS)
	@echo ""
	@echo "=== Installing in container (Linux binaries) ==="
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	$(SAIL) npm install
	@echo ""
	@echo "=== Installing on host (IDE/LSP support) ==="
	npm install
	@echo ""
	@$(MAKE) ncu-verify

.PHONY: ncu-verify
ncu-verify: ## Verify after update: tsc + eslint + vite build
	@echo "=== TypeScript: tsc --noEmit ==="
	$(SAIL) npm run types
	@echo ""
	@echo "=== ESLint ==="
	$(SAIL) npm run lint
	@echo ""
	@echo "=== Vite build ==="
	$(SAIL) npm run build
	@echo ""
	@echo "All checks passed"

# ═══════════════════════════════════════════════════════════════════════════════
# Setup & Cleanup
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: install
install: ## Full install (composer + npm dependencies)
	$(SAIL) composer install
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	$(SAIL) npm install

.PHONY: fresh
fresh: ## Fresh install with migrations and seed
	$(SAIL) composer install
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	$(SAIL) npm install
	$(SAIL) artisan wayfinder:generate --with-form
	$(SAIL) artisan migrate:fresh --seed
	$(SAIL) npm run build

.PHONY: clean
clean: ## Stop containers (preserves node_modules volume)
	$(SAIL) down

.PHONY: clean-all
clean-all: ## Stop containers AND remove node_modules volume
	$(SAIL) down -v

# ═══════════════════════════════════════════════════════════════════════════════
# Database Backup / Restore (dev)
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: db-backup
db-backup: ## Dump dev DB to backups/db/dev/ and rotate
	bash ../../scripts/db/backup.sh --env dev

.PHONY: db-restore
db-restore: ## Restore dev DB from a dump (usage: make db-restore file=path or file=latest)
	@if [ -z "$(file)" ]; then \
		echo "Usage: make db-restore file=path/to/dump.sql.gz"; \
		echo "  Restores the DEV database from a gzip dump (DESTRUCTIVE)."; \
		echo "  Use the newest dump in backups/db/dev/ with: make db-restore file=latest"; \
		exit 1; \
	fi
	@if [ "$(file)" = "latest" ]; then \
		bash ../../scripts/db/restore.sh --env dev; \
	else \
		bash ../../scripts/db/restore.sh --env dev --file "$(file)"; \
	fi

.PHONY: db-refresh
db-refresh: ## Load a prod dump into dev as a FULL MIRROR (usage: make db-refresh [file=path])
	@if [ -z "$(file)" ]; then \
		bash ../../scripts/db/refresh-dev.sh; \
	else \
		bash ../../scripts/db/refresh-dev.sh --file "$(file)"; \
	fi

.PHONY: db-refresh-safe
db-refresh-safe: ## Load a prod dump into dev and scrub leads + Bitrix24 webhook (usage: make db-refresh-safe [file=path])
	@if [ -z "$(file)" ]; then \
		bash ../../scripts/db/refresh-dev.sh --sanitize; \
	else \
		bash ../../scripts/db/refresh-dev.sh --file "$(file)" --sanitize; \
	fi

# ═══════════════════════════════════════════════════════════════════════════════
# Storage Backup / Restore (dev) — attached files in app/backend/storage/app
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: storage-backup
storage-backup: ## Snapshot dev storage to backups/storage/dev/ and rotate
	bash ../../scripts/db/backup-storage.sh --env dev

.PHONY: storage-backup-list
storage-backup-list: ## List dev storage tarballs with sizes
	@ls -lh ../../backups/storage/dev/*.tar.gz 2>/dev/null || echo "  (no tarballs yet)"

.PHONY: storage-restore
storage-restore: ## Restore dev storage from a tarball (usage: make storage-restore file=path or file=latest)
	@if [ -z "$(file)" ]; then \
		echo "Usage: make storage-restore file=path/to/storage.tar.gz"; \
		echo "  Restores the DEV storage tree from a tarball (DESTRUCTIVE)."; \
		echo "  Use the newest tarball in backups/storage/dev/ with: make storage-restore file=latest"; \
		exit 1; \
	fi
	@if [ "$(file)" = "latest" ]; then \
		bash ../../scripts/db/restore-storage.sh --env dev; \
	else \
		bash ../../scripts/db/restore-storage.sh --env dev --file "$(file)"; \
	fi

# ═══════════════════════════════════════════════════════════════════════════════
# Docker Image (production, GHCR) — паритет с .github/workflows/docker-release.yml
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: docker-login docker-build docker-push docker-release

docker-login: ## Login to GHCR (usage: GHCR_PAT=<token> make docker-login)
	@[ -n "$$GHCR_PAT" ] || { echo "Error: GHCR_PAT is not set. Usage: GHCR_PAT=<token> make docker-login"; exit 1; }
	@echo "$$GHCR_PAT" | docker login $(DOCKER_REGISTRY) -u $(DOCKER_USER) --password-stdin

docker-build: ## Build prod image locally like CI (buildx --load, linux/amd64)
	@[ -n "$(GIT_SHA)" ] || { echo "Error: cannot resolve git short SHA"; exit 1; }
	docker buildx build --platform $(PLATFORM) --file Dockerfile \
		--tag $(IMAGE):latest --tag $(IMAGE):$(SHA_TAG) \
		$(if $(VERSION),--tag $(IMAGE):$(VERSION),) \
		--label org.opencontainers.image.revision=$(GIT_REF) \
		--label org.opencontainers.image.source=https://github.com/$(DOCKER_USER)/msav-sites \
		--load .

docker-push: ## Push built tags to GHCR (run docker-login first)
	@[ -n "$(GIT_SHA)" ] || { echo "Error: cannot resolve git short SHA"; exit 1; }
	docker push $(IMAGE):latest
	docker push $(IMAGE):$(SHA_TAG)
	$(if $(VERSION),docker push $(IMAGE):$(VERSION),@true)

docker-release: ## Build + push in one buildx step — exact CI equivalent (run docker-login first)
	@[ -n "$(GIT_SHA)" ] || { echo "Error: cannot resolve git short SHA"; exit 1; }
	docker buildx build --platform $(PLATFORM) --file Dockerfile \
		--tag $(IMAGE):latest --tag $(IMAGE):$(SHA_TAG) \
		$(if $(VERSION),--tag $(IMAGE):$(VERSION),) \
		--label org.opencontainers.image.revision=$(GIT_REF) \
		--label org.opencontainers.image.source=https://github.com/$(DOCKER_USER)/msav-sites \
		--push .
