# Progress

State on 2026-12-25.

## Done and verified in v0.3.0

Materials and deliveries ([decision 8](decisions/008-orders-do-not-know-materials.md)). Checked in a clean clone:

- API: 347 tests pass with the module and 255 without it. Larastan level 8 and Pint are clean.
- Web: 199 tests, types and ESLint are clean.
- End to end in Chromium, Firefox and WebKit: 15 scenarios with the module, 12 without it.
- Deliberate breaks were each caught: a delivery date is ignored, a missing date is ignored, orders of one delivery change separately, locks in any order, a worker marks a material of another team.
- **Update from v0.2.0** with the demo data: 8 orders, their forecasts and 48 lines of history are identical before, after, after going back and after updating again.
- **The steps of the README** were tried with the demo data, from v0.2.0 and straight from v0.1.0 with two holidays in `.env`: orders, forecasts and history are identical after the update. Then a material was added and the copy put back: the old version shows exactly what it showed before.
- Clean install from an archive on empty volumes. The scenarios pass against it in three browsers. When three browsers ran at the same time on one computer, four scenarios failed; one after another they pass.

Not done: an independent review, real phones.

Known since v0.2.0: if the page is left within a few milliseconds after typing in the search field, "Back" shows the search without its last letters. A person is slower than that; an overloaded computer is not.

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

Next: show v0.3.0 to one or two real workshops, then the open issues and [ROADMAP.md](ROADMAP.md).
