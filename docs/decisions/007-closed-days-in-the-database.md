# 7. Closed days live in the database, and the old setting is read once

**Problem.** In v0.1 closed days were in `WORKSHOP_HOLIDAYS` in `.env`. Changing them needed access to the server and a restart, and nobody saw who changed them. An update must not lose the days that are already there.

**Options.**
1. Use both: the setting and the screen.
2. Copy the setting into the database at every start.
3. Copy it once, in the migration that creates the table.

**Choice.** Option 3. With option 1 a day from the setting cannot be opened on the screen. With option 2 it comes back after every restart. A migration runs exactly once.

If the setting has a wrong day, the migration stops, names the wrong value and changes nothing. Skipping it would lose a day silently.

Orders do not store forecasts ([decision 1](001-forecast-is-calculated.md)), so closing a day changes nothing in them. It has its own list of changes, protected by the same database trigger as the history of orders.

**Cost.** After the update the setting does nothing, although it may still be in `.env`. The history of an order does not say "the forecast moved because a day was closed"; the "Closed days" page does.
