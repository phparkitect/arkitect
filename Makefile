.PHONY: test lint fix psalm run all

# there is no phpunit.xml: the suite path has to be given
test:
	vendor/bin/phpunit tests

lint:
	vendor/bin/php-cs-fixer fix --dry-run --diff

fix:
	vendor/bin/php-cs-fixer fix

# psalm lives in tools/ so it is not a dependency of the library
psalm:
	tools/psalm/vendor/bin/psalm

# arkitect checking its own architecture; exits 1 on violations
run:
	php bin/arkitect

all: fix psalm test run
