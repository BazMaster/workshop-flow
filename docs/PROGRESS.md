# Progress

State on 2026-12-25.

## Ready for v0.3.0, not released

Materials and deliveries ([decision 8](decisions/008-orders-do-not-know-materials.md)). Checked in a clean clone:

- API: 347 tests pass with the module and 255 without it. Larastan level 8 and Pint are clean.
- Web: 199 tests, types and ESLint are clean.
- End to end in Chromium, Firefox and WebKit: 15 scenarios with the module, 12 without it.
- Deliberate breaks were each caught: a delivery date is ignored, a missing date is ignored, orders of one delivery change separately, locks in any order, a worker marks a material of another team.
- **Update from v0.2.0** with the demo data: 8 orders, their forecasts and 48 lines of history are identical before, after, after going back and after updating again. Going back after materials were used was not tried: v0.2.0 does not know the new words in the history, so the README asks to use the backup.

Not done: an independent review, a new GIF and screenshot for the README, real phones.

## Done and verified in v0.2.0

- **Scope of v0.2.0:** a manager corrects real dates, the "Closed days" page replaces `WORKSHOP_HOLIDAYS`, the board keeps its tab and filters in the address (issue 3), a wrong day in the old setting is explained (issue 4), end-to-end tests in three browsers (issue 5).
- API: 251 tests pass, Larastan level 8 and Pint are clean. Eleven deliberate breaks of the new code were each caught by a test.
- Web: 112 tests pass, types and ESLint are clean. Deliberate breaks of the new code were each caught.
- End to end: 11 scenarios in Chromium, Firefox and WebKit against the project started with Docker.
- **Update from v0.1.0** with the demo data and two holidays in `.env`: orders, forecasts, history and holidays are identical before and after. A wrong day stops the update with a message and changes nothing. A later start without the setting keeps the days. The backup and the way back from the README were tried too.
- Independent code review in three rounds. The first found nothing serious; the second found one serious mistake in the fixes (an order page could stay empty after a slow answer). All findings are fixed.
- **Release v0.2.0**: installed from its archive on empty volumes, and the scenarios pass against it in Chromium and Firefox.
- v0.1.0: use without demo mode, a walk by a new user, exploratory testing.

## Not verified

- Real phones and Safari itself. WebKit in the tests is the engine of Safari, not Safari.
- A page left open over midnight.
- Work behind a real HTTPS proxy.
- Use by a real workshop.

## Next

Next: review and release v0.3.0, then the open issues and [ROADMAP.md](ROADMAP.md).
