# FitNext — Backend Package 01

**Scope:** Docker development environment, Laravel 12 API, authentication, gym onboarding, roles and gym data isolation. Frontend and workout modules are not included in this package.

## Technology

- PHP 8.2 inside Docker; Composer runs inside the same PHP image.
- Laravel 12 and Sanctum 4; MySQL 8.4; Mailpit for development email.
- Cookie sessions for the future React SPA; expiring bearer tokens for Postman/mobile API clients.
- Roles belong to gym memberships. One membership may have several roles.

No host PHP, Composer, XAMPP or Node installation is needed for this backend package. Docker Desktop must already be running with Linux containers. Check current Windows requirements at https://docs.docker.com/desktop/setup/install/windows-install/ .

## Windows quick start — PowerShell

Extract the archive into `C:\Users\ijasi\Desktop\FitNext`, so the project files are in `FitNext\backend`. Open PowerShell in that backend folder:

```powershell
docker version
docker compose version
powershell -ExecutionPolicy Bypass -File .\scripts\setup.ps1
```

The last command uses a process-local execution policy for this script only. It builds the image, starts MySQL/Mailpit, installs Composer dependencies, generates a missing app key, migrates and runs the feature tests. It preserves existing data and an existing key.

Linux / WSL / macOS:

```sh
sh scripts/setup.sh
```

First setup needs internet access to download Docker images and Composer dependencies. Later starts normally reuse them. No `composer.lock` is bundled because dependencies could not be resolved in the authoring environment. The first successful install generates it; commit that lockfile to your project for repeatable dependency installation.

## Local URLs

| Service | Default URL |
| --- | --- |
| API health | http://localhost:8000/api/v1/health |
| Container health | http://localhost:8000/up |
| Development email inbox | http://localhost:8025 |

MySQL is available only on the Compose network, at `mysql:3306`. It is not published to the host. The API and Mailpit ports bind to localhost. These are development settings, not a production deployment.

## API test flow

Import `docs/FitNext-Foundation.postman_collection.json` into Postman.

1. Edit collection variables `owner_email` and `owner_password`. The supplied values are development examples.
2. Run **Register owner** once.
3. Run **Create API token**. Its script saves the token to `access_token`.
4. Run **Create gym** with a unique `gym_slug`. Its script saves `gym_id`.
5. Run **My account**, **My gyms**, **Gym context**, **Update gym**.
6. Run password reset requests and read the email in Mailpit.
7. Run **Logout all** last. Previously issued tokens should then return 401.

To run a real HTTP happy-path smoke check against the running Docker API:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\smoke.ps1
```

That check creates a disposable development account/gym. It does not remove them because delete endpoints are not part of this module.

## Quality checks

```powershell
docker compose config --quiet
docker compose exec -T api sh scripts/lint.sh
docker compose exec -T api php artisan test
docker compose exec -T api vendor/bin/pint --test
docker compose exec -T api php artisan route:list --path=api/v1
```

If style corrections are needed, run `docker compose exec -T api vendor/bin/pint`, then repeat `--test`. Functional tests use SQLite in memory and do not clear the development MySQL database. Tests cover registration validation, auth/token expiry, rate limiting, reset/revocation, gym scope and roles. MySQL is verified separately by setup migrations and the real HTTP smoke flow; a production concurrency/locking check is not claimed here.

**Authoring verification:** file/reference, JSON/XML/YAML and shell checks are recorded in `docs/VERIFICATION.md`. Docker/PHP were unavailable in the authoring environment, so the image build, Composer install, Laravel feature tests, Pint and HTTP smoke tests have not been executed there. Run the commands above on your Docker machine; no runtime pass result is claimed.

## Daily commands

```powershell
docker compose up -d
docker compose ps
docker compose logs -f api
docker compose exec -T api php artisan migrate
docker compose exec -T api php artisan optimize:clear
docker compose stop
```

`docker compose down` removes containers but preserves named data volumes. `docker compose down -v` deletes the development database and dependency volume; only use it when you intend to discard those data.

## Browser authentication contract

The future frontend will use `http://localhost:5173` consistently with the API at `http://localhost:8000`:

1. `GET /sanctum/csrf-cookie` with credentials.
2. `POST /api/v1/auth/login` with credentials and `X-XSRF-TOKEN`.
3. Protected requests use the session cookie, not a localStorage bearer token.
4. Mutating requests carry the decoded `XSRF-TOKEN` cookie in `X-XSRF-TOKEN`.
5. `POST /api/v1/auth/logout` logs out the browser session.

Do not mix `localhost` and `127.0.0.1`. If ports/origins change, update `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS`, then clear the config cache. Browser CSRF behaviour needs an actual-browser check during frontend integration; feature tests bypass CSRF as Laravel normally does in tests.

## Data and security decisions

- Public registration creates an ordinary user with no gym privileges. Gym creation grants owner role only in the newly created gym, in one database transaction.
- Guests get 401; unrelated/inactive memberships get 404 for gym resources; insufficient roles or inactive gyms get 403.
- Gym lists include only the user's active memberships in active gyms.
- User/gym status, ownership and roles cannot be set through these registration/update payloads.
- Password resets/logout-all rotate the account auth version and remember token, revoke API tokens and clear database sessions. Old browser sessions are rejected by the version check.
- Password reset responses use the same message for existing/missing accounts. Reset token lifetime is 60 minutes and tokens are single-use.
- Reset email links point to a future frontend page. For this backend module, copy the token from the Mailpit email URL into the reset-password request; there is no frontend reset page yet.
- `country_code` validates uppercase two-letter shape; country catalogue validation belongs to the settings module.
- No privileged seed account. No real credentials or user data in this archive. Local sample DB passwords must be changed before any external deployment.

## Next package

Member and trainer management: invitations, status changes, profiles, trainer assignments, scoped permissions and tests. The member/trainer/owner roles are defined now, but CRUD/invitation APIs for those users are not included yet.

## Tamil/Tanglish setup explanation

Docker Desktop open pannitu `backend` folder-la PowerShell open pannunga. `setup.ps1` run pannina PHP, Composer, MySQL ellam containers-kulla work aahum. Local PHP version change panna thevai illa. First Postman-la owner account create panni, token eduthu, gym create pannunga. Gym create pannina antha account-ku antha gym-la owner role automatic-ah varum. Vera gym ID use panni access panna block aahum. Intha package backend foundation mattum; workout APIs next modules-la build pannuvom.
