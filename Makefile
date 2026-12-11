.PHONY: help build watch test testhttp appstore clean selinux deploy dev-up dev-up-nc33 l10n

APP_ID := yet_another_shopping_list
DEV_CONTAINER := yasl-nc

help:
	@echo "make build     - build frontend assets (js/)"
	@echo "make watch     - watch-mode frontend build"
	@echo "make test      - run PHPUnit tests (needs PHP 8.2+; or use docker)"
	@echo "make testhttp  - run the HTTP E2E against the dev container (make dev-up first)"
	@echo "make appstore  - package the app tarball (top-level $(APP_ID)/ folder) into build/"
	@echo "make dev-up    - (re)create the podman dev container (no bind mount)"
	@echo "make dev-up-nc33 - (re)create a Nextcloud 33 (min-version) container on :8081"
	@echo "make deploy    - sync the app into the running dev container + reload Apache"

# Create/recreate the dev container. The app is copied in (no host bind mount,
# so no SELinux relabeling friction); data lives in a named volume.
dev-up:
	-podman rm -f $(DEV_CONTAINER) 2>/dev/null
	-podman volume rm yasl-data 2>/dev/null
	podman run -d --name $(DEV_CONTAINER) \
		-p 8080:80 \
		-e SQLITE_DATABASE=nextcloud \
		-e NEXTCLOUD_ADMIN_USER=admin \
		-e NEXTCLOUD_ADMIN_PASSWORD=admin \
		-e NEXTCLOUD_TRUSTED_DOMAINS=localhost \
		-v yasl-data:/var/www/html/data \
		docker.io/library/nextcloud:34
	@for i in $$(seq 1 24); do \
		curl -s http://localhost:8080/status.php | grep -q '"installed":true' && break; \
		sleep 5; \
	done
	podman exec -u root $(DEV_CONTAINER) chown www-data:www-data /var/www/html/custom_apps
	podman exec $(DEV_CONTAINER) mkdir -p /var/www/html/custom_apps/$(APP_ID)
	@$(MAKE) deploy
	@podman exec -u www-data $(DEV_CONTAINER) php occ app:enable $(APP_ID)
	@podman exec -u www-data $(DEV_CONTAINER) php occ user:setting admin core lang de
	@podman exec -u www-data $(DEV_CONTAINER) php occ app:install notes || true
	@podman exec -u www-data $(DEV_CONTAINER) php occ app:install cookbook || true

# Second dev container on the minimum supported version (Nextcloud 33), port 8081.
# Used for the min-version smoke test; run `make testhttp` against http://localhost:8081.
dev-up-nc33:
	-podman rm -f yasl-nc33 2>/dev/null
	-podman volume rm yasl-data33 2>/dev/null
	podman run -d --name yasl-nc33 \
		-p 8081:80 \
		-e SQLITE_DATABASE=nextcloud \
		-e NEXTCLOUD_ADMIN_USER=admin \
		-e NEXTCLOUD_ADMIN_PASSWORD=admin \
		-e NEXTCLOUD_TRUSTED_DOMAINS=localhost \
		-v yasl-data33:/var/www/html/data \
		docker.io/library/nextcloud:33
	@for i in $$(seq 1 24); do \
		curl -s http://localhost:8081/status.php | grep -q '"installed":true' && break; \
		sleep 5; \
	done
	podman exec -u root yasl-nc33 chown www-data:www-data /var/www/html/custom_apps
	podman exec yasl-nc33 mkdir -p /var/www/html/custom_apps/$(APP_ID)
	@$(MAKE) deploy DEV_CONTAINER=yasl-nc33
	@podman exec -u www-data yasl-nc33 php occ app:enable $(APP_ID)
	@podman exec -u www-data yasl-nc33 php occ user:setting admin core lang de
	@podman exec -u www-data yasl-nc33 php occ app:install notes || true
	@podman exec -u www-data yasl-nc33 php occ app:install cookbook || true

# Copy the app (minus dev artifacts) into the running container and reload Apache
# so opcache picks up the change immediately.
deploy: l10n
	tar -czf - --exclude-vcs --exclude=node_modules --exclude=build --exclude=tools \
		--exclude=tests --exclude=scripts --exclude=compose.yaml --exclude=Makefile \
		--exclude=PLAN.md --exclude=HANDOFF.md --exclude=package-lock.json \
		--exclude=.unipi --exclude=.phpunit.result.cache --exclude=js/main.css \
		--exclude=src -C . . \
		| podman exec -i $(DEV_CONTAINER) tar -xzf - -C /var/www/html/custom_apps/$(APP_ID)
	podman exec $(DEV_CONTAINER) sh -c 'chown -R www-data:www-data /var/www/html/custom_apps/$(APP_ID) 2>/dev/null || true'
	podman exec $(DEV_CONTAINER) sh -c 'kill -USR1 1 2>/dev/null || apachectl -k graceful 2>/dev/null || true'

# Generate l10n/{lang}.js from l10n/{lang}.json (frontend translations).
# Nextcloud does not serve .json files, so the Vue UI needs the .js wrapper.
l10n:
	@node scripts/build-l10n.mjs

build:
	npm ci
	npm run build

watch:
	npm run watch

test:
	@if [ ! -f tools/phpunit.phar ]; then \
		mkdir -p tools && curl -sL -o tools/phpunit.phar https://phar.phpunit.de/phpunit-11.phar; \
	fi
	@command -v phpunit >/dev/null 2>&1 \
		&& phpunit \
		|| (command -v php >/dev/null 2>&1 \
			&& php tools/phpunit.phar \
			|| podman run --rm -w /app -v "$$(pwd)":/app:z docker.io/library/php:8.3-cli \
				php /app/tools/phpunit.phar)

# HTTP-level E2E against the running dev container: exercises the real API
# wiring (body keys <-> controller parameter names) that unit tests can't reach.
testhttp:
	@python3 tools/httpe2e.py http://localhost:8080

# Relabel the repo for container bind mounts on SELinux hosts (Fedora/RHEL).
# Run this after editing files if the dev container suddenly "cannot open" them.
selinux:
	@chcon -R 'system_u:object_r:container_file_t:s0' . 2>/dev/null || true

# Build an app-store-style tarball: everything wrapped in a single top-level
# $(APP_ID)/ folder (store requirement: exactly one top-level folder named
# after the app ID, with appinfo/info.xml inside). Dev artifacts excluded.
appstore: build
	@rm -rf build && mkdir -p build/$(APP_ID)
	@tar -cf build/.stage.tar \
		--exclude-vcs \
		--exclude=node_modules \
		--exclude=build \
		--exclude=.unipi \
		--exclude=tests \
		--exclude=compose.yaml \
		--exclude=Makefile \
		--exclude=tools \
		--exclude=.github \
		--exclude=src \
		--exclude=scripts \
		--exclude=package.json \
		--exclude=package-lock.json \
		--exclude=vite.config.js \
		--exclude=phpunit.xml \
		--exclude=PLAN.md \
		--exclude=HANDOFF.md \
		--exclude=go_live.md \
		--exclude=.phpunit.result.cache \
		--exclude=js/main.css \
		-C . .
	@tar -xf build/.stage.tar -C build/$(APP_ID)
	@rm build/.stage.tar
	@tar -czf build/$(APP_ID).tar.gz -C build $(APP_ID)
	@echo "wrote build/$(APP_ID).tar.gz"

clean:
	rm -rf js build node_modules