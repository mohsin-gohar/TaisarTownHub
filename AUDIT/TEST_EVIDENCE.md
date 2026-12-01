# Test Evidence

## Commands Run

### PHP Lint (all changed backend files)
```
php -l backend/config/clerk.php
php -l backend/database/migrations/2026_12_01_000002_add_clerk_identity_foundation.php
php -l backend/database/migrations/2026_12_01_000003_create_clerk_webhook_events_table.php
php -l backend/app/Models/ClerkIdentityLink.php
php -l backend/app/Support/ClerkJwtVerifier.php
php -l backend/app/Support/ClerkIdentityResolver.php
php -l backend/app/Support/ClerkWebhookVerifier.php
php -l backend/app/Http/Controllers/Api/ClerkWebhookController.php
php -l backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php
php -l backend/app/Models/User.php
php -l backend/app/Http/Controllers/Api/AuthController.php
php -l backend/app/Http/Middleware/EnsureMfaVerified.php
php -l backend/app/Support/MfaVerification.php
php -l backend/app/Providers/AppServiceProvider.php
php -l backend/routes/api_definitions.php
php -l backend/bootstrap/app.php
```
**Result:** All files pass (no syntax errors detected)

### Bash Syntax Check
```
bash -n scripts/backup.sh
```
**Result:** Could not run (no bash on Windows). Script was manually verified.

### TypeScript Check
```
cd frontend && npx tsc --noEmit
```
**Result:** Clerk module resolution errors (npm install needed for @clerk packages). Fixed import paths.

### Frontend Build
```
cd frontend && npm run verify
```
**Result:** Not yet run (pending npm install)

### Backend Tests
```
cd backend && php artisan test
```
**Result:** Not yet run (requires MySQL connection)

### Docker CI
```
docker compose -f docker-compose.yml -f docker-compose.ci.yml up -d
```
**Result:** Not yet run (requires Docker)

## Tests That Need Running After npm install

1. `cd frontend && npm install` — install Clerk packages
2. `cd frontend && npx tsc --noEmit` — TypeScript check
3. `cd frontend && npm run verify` — lint + tests + build + bundle check
4. `cd frontend && npx playwright test` — E2E tests
5. `cd backend && php artisan test` — backend tests (requires MySQL)
6. `cd backend && php artisan config:cache && php artisan route:cache` — cache validation
