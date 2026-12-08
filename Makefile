.PHONY: help build watch test appstore clean selinux

APP_ID := yet_another_shopping_list

help:
	@echo "make build     - build frontend assets (js/)"
	@echo "make watch     - watch-mode frontend build"
	@echo "make test      - run PHPUnit tests (needs PHP 8.2+; or use docker)"
	@echo "make appstore  - package the app tarball into build/"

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

# Relabel the repo for container bind mounts on SELinux hosts (Fedora/RHEL).
# Run this after editing files if the dev container suddenly "cannot open" them.
selinux:
	@chcon -R 'system_u:object_r:container_file_t:s0' . 2>/dev/null || true

# Build an app-store-style tarball: files at archive root, dev artifacts excluded.
appstore: build
	@rm -rf build && mkdir -p build
	tar -czf build/$(APP_ID).tar.gz \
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
		-C . .
	@echo "wrote build/$(APP_ID).tar.gz"

clean:
	rm -rf js build node_modules