# Contributing

Ideas from people who run a workshop are as useful as code. Open an issue and describe the situation.

## Setup

You need Docker. PHP is not needed. Node 24 is needed only for the end-to-end tests and the web dev server.

```sh
docker compose up --build --wait     # the project on http://localhost:8150
```

## Checks

The commands are in the table in [AGENTS.md](AGENTS.md#commands). CI runs the same ones.

## Where things are

- `api/app/Scheduling`: the date calculation in plain PHP. Start with `SchedulerTest.php`: it reads like the rules.
- `api/app/Orders/ChangeOrder.php`: every change of an order goes through this class.
- `web/app`: the Nuxt app.
- `docs/domain.md`: the words and the rules. If code and this file differ, one of them has a bug.
- `docs/decisions`: why things are the way they are.

## Rules

- Change a rule in `docs/domain.md` in the same pull request as the code.
- Add a test that fails without your change.
- Use simple English and only invented names, companies and orders.
- Keep the calculation free of Laravel and the database. A test checks this.

By contributing you agree that your work is under the [MIT license](LICENSE).
