# Contributing

Contributions are **welcome** and will be fully **credited**.

We accept contributions via Pull Requests on [Github](https://github.com/woohoolabs/worm).

## Testing

With Docker Compose v2 and Make installed, run these commands from the checkout.

```sh
make test
make test TEST=tests/Integration/PersistenceTest.php
make test MYSQL_VERSION=9.7
make qa
make test-down
```

`make test` installs the locked Composer dependencies, waits for the dedicated
MySQL database and runs PHPUnit. The database stays available for repeated
runs until `make test-down`. Local runs use the Woohoo Labs PHP 8.6 images and default to MySQL 8.4. The CI
matrix covers PHP 8.4, 8.5 and 8.6 with MySQL 8.0, 8.4, 9.7 and 26.10.

To run PHPUnit directly, install dependencies with `composer install` and run
`vendor/bin/phpunit`. For the integration tests, provide a dedicated MySQL 8.0
or later instance with a database named `probe`. Set `MYSQL_TEST_HOST` and
`MYSQL_TEST_PASSWORD` for its `root` account and optionally `MYSQL_TEST_PORT`
(default `3306`). The tests use temporary tables.

## Running the examples

Run `make up` and open [the example](http://localhost:8081). MySQL loads
`build/db/db.sql` on first startup. Each MySQL version uses its own example
data volume, which survives `make down`. The example database is available on
`127.0.0.1:3308`. Copy `.env.dist` to `.env` to customize the ports, MySQL version
or initial database credentials.

## Pull Requests

- **[PSR-2 Coding Standard](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-2-coding-style-guide.md)** - The easiest way to apply the conventions is to install [PHP Code Sniffer](http://pear.php.net/package/PHP_CodeSniffer).

- **Document any change in behaviour** - Make sure the `README.md` and any other relevant documentation are kept up-to-date.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](http://semver.org/).

- **Create feature branches** - Don't ask us to pull from your master branch.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.
