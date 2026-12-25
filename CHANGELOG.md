# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

## [0.3.0] - 2026-12-25

### Added

- **Materials.** Every stage can have a list of what it needs. Type it line by line or paste a whole list; a doubtful number is a question, not a guess.
- **Delivery dates move the forecast.** A stage does not start before its materials come. The new finish is shown before the date is saved, and the reason stands next to the dates: "Waits for Hinges until Mon 9 Mar". A material without a date marks the forecast as not confirmed.
- **Deliveries** page: what is late, without a date, expected today, this week and later, for all active orders. Mark one delivery for several orders at once, or copy the list for a letter to a supplier.
- Workers mark what has arrived on the phone, with "Undo". Starting without a material is allowed and is kept in the history.
- `WORKSHOP_MATERIALS=false` turns all this off. The data stays.

### Changed

- The API has `forecastConfirmed` in an order and `modules` in the session.

## [0.2.0] - 2026-12-24

### Added

- A manager can correct the real start and finish of a stage when somebody tapped too late. The forecast moves, impossible days are refused, and the history shows the old day, the new day and the reason.
- *Closed days* page: a manager closes one day or a whole break, everybody sees the days and who changed them. All open boards move at once.

### Changed

- Closed days are no longer read from `WORKSHOP_HOLIDAYS` in `.env`. The update moves the days that are there to the new page, once. A wrong day stops the start with a message that names it. See [the update steps](README.md#update-from-v01).

### Fixed

- The tab and the filters of the board stay after a reload, after Back and in a shared link.

### Tests

- The end-to-end scenarios also run in Firefox and WebKit.

## [0.1.0] - 2026-12-24

The first prototype.

### Added

- Board with a timeline of all orders. Drag a stage or use the keyboard to report a delay.
- Orders with stages and dependencies. Dates are calculated in working days; circles are refused.
- A delay for work in progress and a hold for work that cannot start yet, both with a reason.
- Phone screen for the shop: start, finish, report a delay.
- Roles: manager, designer, worker. The server checks them.
- Files with versions.
- History of every change, with the forecast before and after.
- Live updates in all open windows, and a clear conflict when two people change the same order.
- Demo mode with one-click sign-in and invented orders.

[0.3.0]: https://github.com/BazMaster/workshop-flow/releases/tag/v0.3.0
[0.2.0]: https://github.com/BazMaster/workshop-flow/releases/tag/v0.2.0
[0.1.0]: https://github.com/BazMaster/workshop-flow/releases/tag/v0.1.0
