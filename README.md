# Workshop Flow

**When one stage of an order is late, everyone in the workshop sees the new finish date at once.**

![A worker reports a delay on a phone, and the board of the manager moves without a reload](docs/media/demo.gif)

Order and deadline tracking for small manufacturers: people who build counters, signs, furniture or metalwork to order.

## Try it

You need [Docker](https://docs.docker.com/get-docker/).

```sh
git clone https://github.com/BazMaster/workshop-flow.git
cd workshop-flow
docker compose up --build --wait
```

Open <http://localhost:8150> and enter as a manager, a designer or a worker. The people, companies and orders are invented. The first start downloads and builds everything, so it takes a few minutes.

**What to try**

1. Enter as manager. On the board, drag the right edge of *Cutting* in *Oak shop counter* to the right until the label says "2 days of delay", and give a reason. Weekends do not count, so it may take more than two columns. Painting, Assembly and Delivery move, and the order becomes late. *Sign lettering* stays: it does not depend on Cutting.
2. Open a private window next to it and enter as worker. Report a delay there and watch the first window.
3. Open the order and read its history: who, when, why, and how the forecast changed.
4. Open *Change the plan* of one order in two windows, change something different in each, and save both. The second one is stopped, sees what the first one changed, and decides which value to keep. Nothing is overwritten silently.
5. Open *Oak shop counter*, then *Materials* under *Assembly*. Press *Change the date* and choose a day two weeks from now. You see the new finish before you save it: the order becomes late. The board in the other window moves too. *Deliveries* in the menu shows what all orders wait for.

To stop: `docker compose down`. To delete the data too: `docker compose down -v`.

## What it does

- **Dates that calculate themselves.** Stages, dependencies, working days, closed days. A stage that nobody touches moves the forecast every day, so silence does not hide a delay.
- **A board** with all orders on one timeline. Works with a mouse, with a keyboard alone, and as a list on a phone.
- **A phone screen for the shop** with large buttons: Start, Finish, Report a delay.
- **Three roles**, checked on the server for every action and every live channel.
- **Files with versions.** Old drawings stay, the newest one is marked.
- **Materials and deliveries.** What a stage needs and when it comes. A delivery on Monday moves the stage and the finish; a late one keeps moving them until somebody marks it. This module can be turned off.
- **Corrections.** Somebody forgot to tap "Start"? A manager sets the real day, and the dates move.
- **A screen for closed days:** holidays, a summer break, stocktaking. All orders move at once.
- **History** of every change. The database refuses to edit it.
- **Conflicts instead of lost work** when two people change one order.

![The board of orders](docs/media/board.png)

![Deliveries: one late, one without a date, three expected later](docs/media/deliveries.png)

## How it works

```
browser ── :8150 ── app (FrankenPHP)
                     ├─ /api/*   Laravel 13 ── PostgreSQL
                     ├─ /app/*   ── Reverb (WebSocket)
                     └─ the rest: static files of the Nuxt 4 app
```

- [`api/app/Scheduling`](api/app/Scheduling) calculates dates in plain PHP, without Laravel, a database or a clock. Its [tests](api/tests/Unit/Scheduling/SchedulerTest.php) read like the rules.
- [`ChangeOrder`](api/app/Orders/ChangeOrder.php) is the only door for changes: lock, compare the version, change, write history, tell the open browsers.
- Live messages carry an order id and a version, never data. Browsers ask the API, which knows who may see what.

More: [words and rules](docs/domain.md) · [permissions](docs/permissions.md) · [API](docs/api.md) · [decisions and their cost](docs/decisions)

## Limitations

This is a prototype.

- **No capacity.** Two orders can plan the same machine for the same day.
- **Whole working days only**, Monday to Friday. No shifts, no half days, no overlapping stages.
- Only a manager corrects real dates. A worker who forgot to tap "Start" has to ask.
- Closed days are for the whole workshop and are added by hand. There is no list of public holidays.
- People are added with a command, not on a screen.
- Tested in Chromium, Firefox and WebKit (the engine of Safari), but not on real phones.
- Work goes to a team, not to a person.
- Materials are lists of stages, not a stock: no catalogue, no "how many are left", no partly arrived deliveries. The program sends nothing to suppliers.
- Uploads are not scanned for viruses.
- One workshop per installation, English only.
- It has not been used in a real workshop yet and has had no outside security review.

What may come next is in the [roadmap](docs/ROADMAP.md).

## Real use

Read [SECURITY.md](SECURITY.md) first.

1. If you tried the demo, run `docker compose down -v`. It deletes the demo data and the old database password.
2. Copy `.env.example` to `.env`. Set `DEMO_MODE=false`, your own `DB_PASSWORD`, and the name and time zone of your workshop. The time zone decides when a new day starts.
3. Start it and add the first person. The command asks for a password of at least 10 characters.

```sh
docker compose up --build --wait
docker compose exec app with-secrets.sh php artisan person:add "Your Name" you@example.com manager
```

4. Sign in and open *Closed days*: add the holidays of this year.

### Update from v0.2 or v0.1

Orders, dates, files and history stay. Make a copy first, outside the project folder: the database, then the uploaded files with the generated secrets.

```sh
docker compose exec db pg_dump -U workshop -f /tmp/before-update.sql workshop
docker compose cp db:/tmp/before-update.sql ../before-update.sql
docker compose cp app:/data ../before-update-data
```

The last lines of `before-update.sql` must say "PostgreSQL database dump complete". Then take the new version and start it:

```sh
git fetch --tags && git checkout v0.3.0
docker compose up --build --wait
```

If you do not need materials, set `WORKSHOP_MATERIALS=false` in `.env`.

**From v0.1 only:** keep `WORKSHOP_HOLIDAYS` in `.env` for this start: its days move to the *Closed days* page. After that the setting does nothing and you can delete it. If it has a wrong day, the start stops and `docker compose logs setup` names it.

To go back, put the old database in place of the new one. **Everything entered since the update is lost**, so check first that `../before-update.sql` is complete. An older version cannot read a history that has materials in it, so do not skip the old database. If you came from v0.1, write `v0.1.0` below, and put `WORKSHOP_HOLIDAYS` back in `.env` if you deleted it.

```sh
git checkout v0.2.0
docker compose down
docker volume rm workshop-flow_db
docker compose up --wait db
docker compose cp ../before-update.sql db:/tmp/before-update.sql
docker compose exec db psql -U workshop -v ON_ERROR_STOP=1 -q -f /tmp/before-update.sql workshop
docker compose up --build --wait
```

## Development

Commands for tests, static analysis and code style are in [AGENTS.md](AGENTS.md#commands); how to take part is in [CONTRIBUTING.md](CONTRIBUTING.md). The project was built with AI coding agents under the direction of the author; the rules they worked by are in the same file.

[MIT](LICENSE)
