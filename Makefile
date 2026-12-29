# ═══════════════════════════════════════════════════════════════════════════════
# Makefile for Laravel Sail Environment
# ═══════════════════════════════════════════════════════════════════════════════

SAIL = ./vendor/bin/sail
VITE_PORT ?= 5173

# ── Docker image (production, GHCR) ──
# Параметры реестра/владельца перебиваются через env или переменной make.
# IMAGE_NAME совпадает с именем GitHub-репозитория (github.com/mvandrew/community-treasury).
DOCKER_REGISTRY ?= ghcr.io
DOCKER_USER     ?= mvandrew
IMAGE_NAME      ?= community-treasury
IMAGE           := $(DOCKER_REGISTRY)/$(DOCKER_USER)/$(IMAGE_NAME)

# linux/amd64 — как в CI (single-platform). На arm64-хосте собирается через эмуляцию
# (QEMU/binfmt — идут в комплекте Docker Desktop). Override: make docker-build PLATFORM=...
PLATFORM ?= linux/amd64

# Тег коммита для проверенного образа.
GIT_SHA := $(shell git rev-parse --short=7 HEAD 2>/dev/null)
GIT_REF := $(shell git rev-parse HEAD 2>/dev/null)
SHA_TAG := sha-$(GIT_SHA)

# Тег версии без префикса v.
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
	@echo "  make shell-mysql     Open MariaDB CLI"
	@echo "  make shell-redis     Open Redis CLI"
	@echo ""
	@echo "Artisan Commands:"
	@echo "  make artisan args=.. Run artisan command"
	@echo "  make tinker          Open Laravel Tinker"
	@echo "  make routes          List all routes"
	@echo "  make wayfinder       Generate Wayfinder TypeScript routes"
	@echo ""
	@echo "Database:"
	@echo "  make migrate         Run migrations"
	@echo "  make migrate-fresh   Fresh migrations with seed"
	@echo "  make rollback        Rollback last migration"
	@echo "  make seed            Run database seeders"
	@echo ""
	@echo "Docker Image (GHCR, prod):"
	@echo "  make docker-login    Login to GHCR (needs GHCR_PAT env var)"
	@echo "  make docker-build    Build the release candidate locally (linux/amd64)"
	@echo "  make docker-verify   Run checks, build and test the local image"
	@echo "  make docker-push     Publish the verified image from a protected release tag"
	@echo "                       Optional: VERSION=1.2.3, BUILD_FLAGS=--no-cache"
	@echo ""
	@echo "Queue Management:"
	@echo "  make queue-work q=.. Start worker for specific queue (default: default)"
	@echo "  make queue-work-all  Start worker for default queue"
	@echo "  make queue-status    Show pending jobs count"
	@echo "  make queue-failed    List failed jobs"
	@echo "  make queue-retry id= Retry specific failed job"
	@echo "  make queue-retry-all Retry all failed jobs"
	@echo "  make queue-flush     Delete all failed jobs"
	@echo ""
	@echo "Testing & Quality:"
	@echo "  make test            Run PHPUnit/Pest tests"
	@echo "  make test-filter f=. Run specific test"
	@echo "  make pint            Run Laravel Pint (code style)"
	@echo "  make stan            Run PHPStan (static analysis, level 7)"
	@echo "  make types           Run TypeScript type check (tsc --noEmit)"
	@echo "  make ci-check        Full check: pint --test + stan + types + test"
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
queue-work: ## Start queue worker (usage: make queue-work q="default")
	$(SAIL) artisan queue:work --queue=$(or $(q),default)

.PHONY: queue-work-all
queue-work-all: ## Start worker for the default queue
	$(SAIL) artisan queue:work --queue=default

.PHONY: queue-status
queue-status: ## Show pending jobs count on the default queue
	$(SAIL) artisan queue:monitor default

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

.PHONY: stan
stan: ## Run PHPStan static analysis (level 7, larastan)
	$(SAIL) php vendor/bin/phpstan analyse --memory-limit=512M

.PHONY: types
types: ## Run TypeScript type check (tsc --noEmit)
	$(SAIL) npm run types:check

.PHONY: ci-check
ci-check: ## Full check: pint --test + stan + types + test (composer ci:check equivalent)
	$(SAIL) exec laravel.test ./vendor/bin/pint --parallel --test
	$(SAIL) npm run lint:check
	$(SAIL) npm run format:check
	$(SAIL) npm run types:check
	$(SAIL) artisan test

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
npm-install: ## Install npm dependencies (container + host for IDE)
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	@echo "=== Installing in container (Linux binaries, named volume) ==="
	$(SAIL) npm install
	@echo ""
	@echo "=== Installing on host (macOS/Windows binaries for IDE/LSP) ==="
	npm install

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
	$(SAIL) npm run types:check
	@echo ""
	@echo "=== ESLint (check only) ==="
	$(SAIL) npm run lint:check
	@echo ""
	@echo "=== Vite build ==="
	$(SAIL) npm run build
	@echo ""
	@echo "All checks passed"

# ═══════════════════════════════════════════════════════════════════════════════
# Setup & Cleanup
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: install
install: ## Full install (composer + npm dependencies, container + host)
	$(SAIL) composer install
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	@echo "=== Installing npm in container (Linux binaries, named volume) ==="
	$(SAIL) npm install
	@echo ""
	@echo "=== Installing npm on host (macOS/Windows binaries for IDE/LSP) ==="
	npm install

.PHONY: fresh
fresh: ## Fresh install with migrations and seed
	$(SAIL) composer install
	@$(SAIL) root-shell -c 'chown sail:sail /var/www/html/node_modules 2>/dev/null' || true
	@echo "=== Installing npm in container (Linux binaries, named volume) ==="
	$(SAIL) npm install
	@echo ""
	@echo "=== Installing npm on host (macOS/Windows binaries for IDE/LSP) ==="
	npm install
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
# Docker Image (production, GHCR)
# ═══════════════════════════════════════════════════════════════════════════════

.PHONY: docker-login docker-build docker-push docker-release

docker-login: ## Login to GHCR (usage: GHCR_PAT=<token> make docker-login)
	@[ -n "$$GHCR_PAT" ] || { echo "Error: GHCR_PAT is not set. Usage: GHCR_PAT=<token> make docker-login"; exit 1; }
	@echo "$$GHCR_PAT" | docker login $(DOCKER_REGISTRY) -u $(DOCKER_USER) --password-stdin

.PHONY: docker-checks docker-verify docker-smoke

docker-checks: ## Build assets and run tests, PHPStan and TypeScript with disposable MariaDB
	docker buildx build $(BUILD_FLAGS) --platform $(PLATFORM) --target checks --load --tag $(IMAGE):checks-$(SHA_TAG) .
	python3 scripts/check-image.py $(IMAGE):checks-$(SHA_TAG) --checks

docker-build: ## Build the local release candidate without publishing
	@test -n "$(GIT_SHA)"
	docker buildx build $(BUILD_FLAGS) --platform $(PLATFORM) --file Dockerfile \
		--tag $(IMAGE):$(SHA_TAG) \
		$(if $(VERSION),--tag $(IMAGE):$(VERSION),) \
		--label org.opencontainers.image.revision=$(GIT_REF) \
		--label org.opencontainers.image.source=https://github.com/$(DOCKER_USER)/community-treasury \
		--load .

docker-smoke: ## Check the built image with temporary data
	python3 scripts/check-image.py $(IMAGE):$(SHA_TAG)

docker-verify: ## Verify the release without registry access
	$(MAKE) docker-checks
	$(MAKE) docker-build
	$(MAKE) docker-smoke

docker-push: ## Publish the image ID passed by the verification job
	@test "$$GITHUB_ACTIONS" = true && test "$$GITHUB_EVENT_NAME" = push && \
		test "$$GITHUB_REF_TYPE" = tag && test "$$GITHUB_REF_PROTECTED" = true && \
		test "$$GITHUB_REF_NAME" = "v$$VERSION" && test "$$GITHUB_SHA" = "$(GIT_REF)"
	@printf '%s\n' "$$VERSION" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+$$'
	@test -n "$$VERIFIED_IMAGE" && test "$$VERIFIED_IMAGE" = "$$(docker image inspect --format '{{.Id}}' $(IMAGE):$(SHA_TAG))"
	@test "$$VERIFIED_IMAGE" = "$$(docker image inspect --format '{{.Id}}' $(IMAGE):$(VERSION))"
	@test -n "$$GITHUB_STEP_SUMMARY"
	docker push $(IMAGE):$(SHA_TAG)
	docker push $(IMAGE):$(VERSION)
	@digest=$$(docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$$VERIFIED_IMAGE" | grep -F '$(IMAGE)@sha256:' | head -1); \
		test -n "$$digest" && printf '%s %s %s\n' "$(GIT_REF)" "$(VERSION)" "$$digest" >> "$$GITHUB_STEP_SUMMARY"

docker-release: docker-push
