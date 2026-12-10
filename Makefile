.PHONY: help up down composer-install composer-update test test-down phpstan cs cs-fix qa release
.DEFAULT_GOAL := help
$(VERBOSE).SILENT:

export LOCAL_UID := $(shell id -u)
export LOCAL_GID := $(shell id -g)

PHP = docker compose run --rm --no-deps worm-php
EXAMPLES = docker compose -f docker-compose.examples.yml

help: ## Print the help screen
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'

up: vendor/autoload.php ## Start the web server and database for the examples
	$(EXAMPLES) up -d --wait

down: ## Stop the examples and keep their data
	$(EXAMPLES) down

vendor/autoload.php: composer.json composer.lock
	$(MAKE) composer-install

composer-install: ## Install Composer dependencies
	$(PHP) composer install --no-interaction
	touch vendor/autoload.php

composer-update: ## Update Composer dependencies
	$(PHP) composer update

test: vendor/autoload.php ## Run the PHPUnit unit and MySQL integration tests
	docker compose up -d --wait worm-test-mysql
	$(PHP) php vendor/bin/phpunit $(TEST)

test-down: ## Stop the local test database
	docker compose down

phpstan: vendor/autoload.php ## Run PHPStan to perform static analysis
	$(PHP) composer phpstan

cs: vendor/autoload.php ## Run PHP CodeSniffer to detect issues with coding style
	$(PHP) composer phpcs

cs-fix: vendor/autoload.php ## Run PHPCBF to automatically fix issues with coding style
	$(PHP) php vendor/bin/phpcbf

qa: test phpstan cs ## Test code quality

release: qa ## Release a new version of the library
	./vendor/bin/releaser release
