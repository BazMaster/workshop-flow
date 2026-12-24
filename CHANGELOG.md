# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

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

[0.2.0]: https://github.com/BazMaster/workshop-flow/releases/tag/v0.2.0
[0.1.0]: https://github.com/BazMaster/workshop-flow/releases/tag/v0.1.0
