# Contributing

Thanks for helping. Small, focused pull requests are easiest to review.

1. `composer run setup` installs everything with SQLite.
2. `composer run start` runs the app at http://127.0.0.1:8000 with a queue worker.
3. `php artisan test` and `npm test` must pass on your machine.

Code style: Laravel 13, Inertia + Vue 3 in plain JavaScript (no TypeScript), Tailwind,
SCSS with `@use`, eager-loaded Eloquent relations (lazy loading throws in development).
Run `vendor/bin/pint` before you commit.

New interface text goes through `t('...')` and gets a Bangla line in `lang/bn.json`.
