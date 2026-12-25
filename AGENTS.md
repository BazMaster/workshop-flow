# AGENTS.md

Instructions for every AI agent working in this repository. `CLAUDE.md` only imports this file, so edit the rules here.

## Project

Workshop Flow tracks projects and deadlines for small manufacturers. When one stage is late, the dependent stages move and everyone sees the new date.

**Stack:** Laravel 13 API, PostgreSQL, Laravel Reverb, Nuxt, TypeScript, Pest, Vitest, Playwright.

**Out of scope:** inventory (the list of materials of a stage is not a stock), accounting, several companies in one database, a mobile app, a Windows program.

## Start of every session

1. If `.local/PROMPT.md` exists, read it. It holds the owner's goal, permissions and limits, and it wins over this file if they conflict.
2. Read `docs/PROGRESS.md` and `docs/PLAN.md` if they exist, then check `git status` and the last commits.
3. Continue from the next unfinished step. Do not restart finished work.

## Commands

PHP and Composer run in Docker, not on the host. Keep this table correct. `dev` below means `docker compose -f compose.dev.yml run --rm`.

| Task | Command |
|---|---|
| Start the project on http://localhost:8150 | `docker compose up --build --wait` |
| Fill the demo again | `docker compose exec app with-secrets.sh php artisan demo:fill --fresh` |
| Install packages for development | `dev api composer install`, `dev web npm ci` |
| API tests | `dev api composer test` |
| API tests without the materials module | `dev api composer test:without-materials` |
| One API test | `dev api vendor/bin/pest --filter "a delay moves"` |
| API static analysis | `dev api composer analyse` |
| API code style: check, fix | `dev api composer style`, `dev api composer style:fix` |
| Web tests, types, code style | `dev web npm test`, `dev web npm run typecheck`, `dev web npm run lint` |
| End-to-end tests in three browsers (the project must run) | `cd e2e && npm ci && npx playwright install && npm test` |
| End-to-end tests in one browser | `cd e2e && npm test -- --project=firefox` (or `chromium`, `webkit`) |

Host ports: use only 8150-8159.

## Rules specific to this project

- Keep schedule calculation free of Laravel and the database. It is the core of the project and needs the most tests.
- Reject circular dependencies, and account for working days.
- Orders, dates and history do not know the module `api/app/Materials`. It answers through `Orders\StageNeeds`, and only `Orders\Forecast` asks. `ArchitectureTest` checks it, and all tests must pass with the module on and off.
- Enforce permissions on the server. Test forbidden actions for every role, including WebSocket channels.
- If two people edit the same order, the second one sees a conflict. No change is lost silently.
- Record who changed what and when for every business change.
- Demo sign-in works only in demo mode.
- Limit uploaded files by size and type.
- The board must work with a keyboard and on a phone.
- All companies, people and orders are invented.

## Code

- Write simple, readable code. A person must be able to explain every part of it.
- Use strict types in PHP and strict mode in TypeScript.
- Check library APIs in the official documentation for the installed version, not from memory.
- Add a dependency only when the project is clearly worse without it.
- Record important choices in `docs/decisions/`: problem, options, choice, cost. Keep each under 30 lines.

## Tests

- Test behaviour, not implementation details. Make sure an important test fails when the code is broken.
- Tests must not call live external services.
- Never weaken a test, a type or a static analysis rule only to get a green result.
- Before calling a task done, run the tests, static analysis and code style, and try the change in the running project.

## Working with several agents

- One lead agent owns the plan, the architecture, merging and the final check.
- Run at most three agents at once, only on independent tasks. Two agents never edit the same files. For parallel code use separate worktrees in `.local/worktrees/`.
- Give each agent a goal, its files, its limits, acceptance criteria and a check command.
- An agent's report is not proof. Review the diff and run the checks before merging.
- Code is reviewed by an agent that did not write it.

## Git

- Work in branches. Merge to `main` only when every CI check is green.
- Keep commits small, with messages that explain why.
- Never rewrite history that has been pushed.
- Commit with the author already configured in this repository. Do not change it.

## This repository is public

- Never commit `.env` files, keys, tokens, personal data, real customer data or anything from `.local/`.
- Check the staged diff for secrets before every commit.
- Use invented names and data only.
- Put a number in the README only if it can be reproduced: give the command, the conditions and the date.
- State limitations honestly. Never invent users, reviews or statistics.

## Keep these files current

| File | Purpose |
|---|---|
| `docs/PLAN.md` | Scope, architecture, stages, tasks and acceptance criteria |
| `docs/PROGRESS.md` | Done and verified, in progress, next step. Update after every task |
| `docs/ROADMAP.md` | What comes after the prototype |
| `CHANGELOG.md` | Changes that users will notice |

Documentation, code and commits are in simple English.
