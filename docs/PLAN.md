# Plan for v0.1.0

## Goal

A small manufacturer sees every order on one board. When a stage is late, the stages that depend on it move, and everyone sees the new finish date without reloading the page.

## Scope

In: orders, stages, dependencies, calculated dates, roles, versioned files, history, live updates, edit conflicts, demo mode.
Out: inventory, accounting, several companies in one database, a mobile app, a Windows program. More limits are in [domain.md](domain.md).

## Architecture

```
browser ── :8150 ── app (FrankenPHP)
                     ├─ /api/*   Laravel ── PostgreSQL
                     ├─ /app/*   ── reverb (WebSocket)
                     └─ the rest: static files of the Nuxt app
```

One address means one session cookie, no CORS and no tokens in the browser.

| Part | Responsibility |
|---|---|
| `api/app/Scheduling` | Dates only. Plain PHP: no Laravel, no database, no clock |
| `api/app/Orders` | Orders and stages: rules, version check, HTTP |
| `api/app/Files` | File versions, limits, download |
| `api/app/Audit` | History: write and read |
| `api/app/Materials` | Since 0.3: what a stage waits for. Can be turned off; the orders do not know it ([decision 8](decisions/008-orders-do-not-know-materials.md)) |
| `api/app/Access` | People, roles, sign-in, channels |
| `web/` | Nuxt app without server rendering: board, order, shop screen |
| `e2e/` | Playwright scenarios against the running project |

The contract between `api/` and `web/` is [api.md](api.md).

## Stages

| # | Stage | Done when |
|---|---|---|
| 1 | Domain | An independent review has no "must fix" left |
| 2 | Frame and sign-in | `docker compose up` shows the app; demo sign-in works; CI is green; forbidden actions are tested |
| 3 | Dates | The example in `domain.md` is a passing test; circles are refused; closed days are skipped |
| 4 | Board | Drag and keyboard both report a delay; a phone can start and finish a stage |
| 5 | Files and history | A new version keeps the old one; every change has an entry that cannot be edited |
| 6 | Live updates | A second window changes without a reload; an old form gets a conflict, not a silent loss |
| 7 | Release | Playwright scenarios pass; a clean copy starts from the README; an independent review has no serious findings; v0.1.0 is published |

Stages 4 to 6 depend on 2 and 3. The API and the interface are built in parallel after the contract is fixed.

## Risks

| Risk | Answer |
|---|---|
| A forecast saved in the database becomes old overnight | Do not store it, calculate on every read ([decision 1](decisions/001-forecast-is-calculated.md)) |
| A live message leaks a hidden field | Messages carry only the order id and version |
| Reverb is down when someone saves | The change is saved anyway; the browser reloads data after reconnecting |
| Drag does not work for everybody | Everything also works through a dialog with buttons |
| Docker on Windows is slow with mounted folders | `vendor` and `node_modules` live in Docker volumes |
