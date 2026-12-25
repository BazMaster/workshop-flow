# API

The contract between `api/` and `web/`. Everything is on one address, JSON, `camelCase`. Dates are `YYYY-MM-DD` in the workshop's time zone; moments are ISO 8601 in UTC, and the interface shows them in the zone from `workshop.timeZone`.

Sign-in uses a session cookie. Requests that change something also send the `X-XSRF-TOKEN` header with the value of the `XSRF-TOKEN` cookie.

| Method and path | Body | Answer |
|---|---|---|
| `GET /api/session` | | `Session` |
| `POST /api/session` | `email`, `password` | `Session` |
| `DELETE /api/session` | | 204 |
| `POST /api/demo-session` | `role` | `Session`; 404 unless demo mode |
| `GET /api/orders?state=active` | | `{ data: Order[] }`; `active`, `completed` or `cancelled` |
| `POST /api/orders` | `Plan` | 201, `{ data: Order }` |
| `GET /api/orders/{id}` | | `{ data: Order }` |
| `PUT /api/orders/{id}` | `version` + `Plan` | `{ data: Order }` |
| `POST /api/orders/{id}/cancel` | `version`, `reason` | `{ data: Order }` |
| `POST /api/orders/{id}/restore` | `version` | `{ data: Order }` |
| `POST /api/stages/{id}/start` | `version` | `{ data: Order }` |
| `POST /api/stages/{id}/finish` | `version` | `{ data: Order }` |
| `POST /api/stages/{id}/step-back` | `version`, `reason` | `{ data: Order }` |
| `PUT /api/stages/{id}/delay` | `version`, `days` 0-60, `reason` (needed unless 0) | `{ data: Order }` |
| `PUT /api/stages/{id}/hold` | `version`, `until` (date or null), `reason` (needed with a date) | `{ data: Order }` |
| `PUT /api/stages/{id}/dates` | `version`, `startedOn`, `finishedOn` (null for a stage in progress), `reason` | `{ data: Order }` |
| `GET /api/closed-days` | | `{ data: ClosedDays }` |
| `POST /api/closed-days` | `from`, `to` (at most 62 days), `name?` | 201, `{ data: ClosedDays }` |
| `DELETE /api/closed-days/{day}` | | `{ data: ClosedDays }`; 404 if the day is not in the list |
| `GET /api/material-names` | | `{ data: string[] }`, the names used most recently |
| `POST /api/stages/{id}/materials` | `version`, `items` (1-50 of `name`, `quantity?`, `unit?`) | 201, `{ data: Order }` |
| `PUT /api/materials/{id}` | `version`, `name`, `quantity`, `unit` | `{ data: Order }` |
| `DELETE /api/materials/{id}?version=4` | | `{ data: Order }` |
| `PUT /api/materials/expected` | `orders`, `expectedOn` (date or null) | `{ data: Order[] }` |
| `POST /api/materials/expected/preview` | `materials` (ids), `expectedOn` | the finish of each order before and after; saves nothing |
| `PUT /api/materials/arrived` | `orders`, `arrived` (true or false) | `{ data: Order[] }` |
| `GET /api/orders/{id}/history` | | `{ data: HistoryEntry[] }`, newest first |
| `POST /api/orders/{id}/files` | form: `version`, `file`, `name?` | 201, `{ data: Order }` |
| `POST /api/files/{id}/versions` | form: `version`, `file` | 201, `{ data: Order }` |
| `GET /api/file-versions/{id}/download` | | the file, always as an attachment |
| `POST /api/broadcasting/auth` | `socket_id`, `channel_name` | channel signature |

## Types

The TypeScript source is [`web/app/types/api.ts`](../web/app/types/api.ts).

A `Plan` is the whole order form: `title`, `customer`, `customerContact`, `internalNote`, `startDate`, `dueDate`, `stages[]`. Each stage has a `key`, `name`, `team`, `durationDays`, `notBefore` and `dependsOn` (a list of keys). The key of an existing stage is its id as a string; a new stage has any other key, for example `new-1`. Stages missing from the list are removed.

`ClosedDays` has `days` (all of them, the earliest first), `changes` (the last 50, newest first) and `can.edit`.

`Order.forecastConfirmed` is false when a stage that has not started waits for a material without a date.

**Materials** exist only when `Session.modules.materials` is true; otherwise their addresses answer 404 and stages have no `materials`. A quantity is text, for example `"2.5"`: above zero, at most 7 digits before the point and 3 after it. In the two group requests `orders` is a list of `{ id, version, materials: [ids] }`, at most 200 materials in all. All orders change or none; a 409 has the first order that did not fit.

## Errors

| Status | When | Body |
|---|---|---|
| 401 | Not signed in | `message` |
| 403 | The role does not allow it | `message` |
| 404 | Not found | `message` |
| 409 | The order changed after the version you sent | `message`, `code: "order_changed"`, `order`, `changes: HistoryEntry[]` made since your version |
| 419 | The session expired | `message` |
| 422 | Wrong input, a circle, or a rule such as "Drawing is not done yet" | `message`, `errors` |
| 429 | Too many sign-in attempts | `message` |

Checks run in this order: signed in, role, input, version, rules.

## Live updates

Connect with the Pusher protocol to `/app/{key}` on the same address; the key comes from `GET /api/session`. The channel `private-board` sends `order.changed` with `{ id, version }`. Ask the API for the order after that. The same channel sends `calendar.changed` without data when a day was closed or opened: ask for the session and for the orders on the screen again.
