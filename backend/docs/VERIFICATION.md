# Verification — Backend Docker Package 01

## Checks executed in the authoring environment

- JSON: composer manifest and Postman collection parse successfully.
- PHPUnit XML parses; test encryption key is 32 bytes.
- Compose YAML parses; services, database readiness, volumes and local port bindings checked.
- All shell scripts pass sh -n.
- Required Laravel storage/cache/view directories present.
- 52 PHP source files pass lexical bracket and local import reference checks (not PHP syntax/runtime validation).
- 26 feature test methods and 13 Postman requests present.
- No real .env, credentials, dependency binaries or user data bundled.

## Checks not executed

Docker and PHP are not installed in this authoring environment. Docker image builds, Composer dependency resolution, `php -l`, Laravel feature tests, Pint, MySQL migrations and real HTTP/browser smoke checks could not be executed. The package includes scripts to run them on your Docker host. This is an implementation package awaiting runtime verification, not a claimed passing deployment.

Run `scripts/setup.ps1`, then `scripts/smoke.ps1`; see README for detailed commands.
