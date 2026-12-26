# Hirgal

Hirgal is a project management and team collaboration application built with Laravel, Inertia, and React. Its versioned REST API is served under `/api/v1`.

The canonical Laravel application root is this repository directory. Application code, configuration, dependencies, documentation, and tests are kept together here; do not create or maintain a nested copy of the project.

## Project status

The workspace includes projects, teams, task lists and Kanban, My Work, appointments and RSVP, habits, notifications, activity logs, and user administration. Account access includes invitations, password reset, and two-factor sign-in. Task comments, attachments, and mentions have database foundations and remain pending in the API and workspace.

See [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) for the architecture, security and authorization decisions, implemented modules, completed phases, known issues, and roadmap.

## Requirements

- PHP 8.4
- Composer
- Node.js and npm for the configured Vite build
- SQLite for the PHPUnit in-memory test suite; MySQL 8 for production and MySQL-specific database tests

## Local setup

From the repository root:

```sh
composer install
```

Create a local `.env` from `.env.example` if needed, configure its database and mail settings, then generate the application key:

```sh
php artisan key:generate
```

Run migrations only against a new or intentionally selected development database:

```sh
php artisan migrate
```

The [frontend/](frontend/) directory contains the React and TypeScript workspace. The Laravel build uses its Inertia entry point. Install both sets of Node dependencies before building.

```sh
npm ci
npm ci --prefix frontend
npm run build
```

## Verification

Run the PHPUnit suite:

```sh
php artisan test --compact
```

Inspect registered application routes:

```sh
php artisan route:list --except-vendor
```

Run the frontend checks:

```sh
npm --prefix frontend run typecheck
npm --prefix frontend run lint
npm --prefix frontend test
```

## Project documentation

- [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) — authoritative project and architecture context
- [AGENTS.md](AGENTS.md) — Laravel and agent development instructions
- [CLAUDE.md](CLAUDE.md) — compatible copy of the agent instructions
- [docs/](docs/) — API and database specifications
- [frontend/README.md](frontend/README.md) — frontend setup, architecture, API contracts, and authentication strategy
