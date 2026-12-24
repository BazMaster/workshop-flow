# Security

## Reporting a problem

Please do not put the details into a public issue. If this repository shows a [Report a vulnerability](https://github.com/BazMaster/workshop-flow/security) button, use it. If not, open an issue that says only "I found a security problem", and the maintainer will offer a private way. Describe the steps and what an attacker gains. This is a small project with one maintainer, so there is no promised answer time.

Only the latest release gets fixes.

## Before you put real data into it

This is a prototype. It has not had an outside security review.

- Start with an empty database and `DEMO_MODE=false`. In demo mode anybody who opens the page can enter as a manager.
- Set your own `DB_PASSWORD` before the first start.
- Put it behind an HTTPS proxy, and set `SESSION_SECURE_COOKIE=true` and `TRUSTED_PROXIES`. Without the second one, all people share one limit of sign-in attempts.
- Set `REVERB_ALLOWED_ORIGINS` to the host name that people use.
- Make backups of the `db` and `data` volumes. `data` holds the uploaded files and the generated secrets.

## What is protected, and how

- The server checks every action by role, including live channels. The table is in [docs/permissions.md](docs/permissions.md).
- Live messages carry only an order id and a version number, or the fact that the calendar changed.
- Uploads: up to 10 MB, a short list of types, the content is checked against the extension. Files are always sent as downloads. There is **no virus scan**.
- Sign-in attempts are limited. There is no second factor and no password reset by email.
- History cannot be changed through the application, and a database trigger refuses changes. The owner of the database can still remove the trigger.
