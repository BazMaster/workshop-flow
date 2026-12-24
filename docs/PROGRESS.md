# Progress

State on 2026-12-24.

## Done and verified

- **Whole scope of v0.1.0** from [PLAN.md](PLAN.md), stages 1 to 6.
- API: 204 tests pass, Larastan level 8 and Pint are clean. Eight deliberate breaks of the code were each caught by a test.
- Web: 88 tests pass, types and ESLint are clean.
- End to end: 8 scenarios pass against the project started with `docker compose up --build --wait`, locally and in CI.
- Use without demo mode: own database password, first person added by command, sign-in works, demo sign-in is closed.
- **Release v0.1.0**: installed from its archive, and all 8 end-to-end scenarios pass against it.
- A new user, given only the README, started a fresh copy and did every step in it.
- Independent code review: two serious and six minor findings, then three minor ones after the fixes. All are fixed.
- Exploratory testing: dates of 6 orders compared with a separate calculation, parallel requests, every action as every role, phone width. No serious failure. Eight of ten minor ones are fixed, two are open issues.

## Not verified

- Real phones, and browsers other than Chromium.
- A page left open over midnight.
- Work behind a real HTTPS proxy.
- Use by a real workshop.

## Next

v0.1.0 is released. Next: the open issues and [ROADMAP.md](ROADMAP.md).
