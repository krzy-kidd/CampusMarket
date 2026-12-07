# RECREO API

This directory contains the Laravel 13 REST API for the React application.
The repository-level [README](../README.md) is the source of truth for local
setup, deployment, marketplace behavior, and release checks.

## Backend conventions

- API routes are in `routes/api.php`; request handling is in
  `app/Http/Controllers/Api/`.
- MySQL schema and integrity triggers are maintained in
  `database/mysql_schema.sql`. Existing-database upgrades are separate SQL
  scripts in `database/mysql_phase_*_upgrade.sql` and
  `database/sql/migrations/`.
- Parameterized runtime SQL belongs in `database/sql/` and is executed through
  `app/Support/SqlFile.php`.
- COR documents and report/dispute evidence use Laravel's private `local`
  storage disk. Listing and profile images use the disk configured by
  `LISTING_IMAGE_DISK`.
- PHP migrations are not used. Do not run `php artisan migrate` for this
  project.

## Local API commands

From this directory, install dependencies, create `.env` from `.env.example`,
and generate the application key as described in the root README. Start the
local API with `./serve.ps1`; start the periodic tasks separately with
`php artisan schedule:work`. The React/Vite development server runs from the
`frontend/` directory.
