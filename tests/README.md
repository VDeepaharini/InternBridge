# INTERNBRIDGE verification commands

Run from the project root. Use a disposable test database and synthetic test accounts for workflow tests. The included database smoke test performs only `SELECT 1` and never changes data.

## PHP

```powershell
php -v
Get-ChildItem backend,tests -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
php tests/security/csrf_smoke.php
php tests/database/database_smoke.php
```

## Python AI service

```powershell
python -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install -r ai-service/requirements.txt -r ai-service/requirements-dev.txt
python -m pytest -q ai-service
```

## Composer

```powershell
Set-Location backend
composer validate --strict
composer audit
composer install --no-dev --prefer-dist --optimize-autoloader
Set-Location ..
```

## JavaScript

Use Node.js to syntax-check the inline scripts in each frontend HTML file and any external JavaScript files. A browser-level test is still required for login, session cookies, CSRF propagation, role authorization and uploads.

Do not point tests at the user's live database. The database smoke test is read-only; full CRUD tests must use an isolated disposable database.
