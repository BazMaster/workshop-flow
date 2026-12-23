# Progress

Work is on the branch `frame`, pull request #1. Nothing is released yet.

## Done and verified

- Domain and permissions, reviewed before the code. Six problems were found and fixed.
- API: 183 tests pass, Larastan level 8 and Pint are clean. Eight deliberate breaks of the code were each caught by a test.
- The project starts with `docker compose up --build --wait`.
- End-to-end scenarios passed locally before the review fixes: late stage with a second window, keyboard, forbidden actions, conflict, file versions.
- Independent code review: two serious and six minor findings. All API and Docker findings are fixed with tests. The web findings are fixed in commits f939e94 and 16bbc11.

## Not verified yet

- The running project and the end-to-end tests after the review fixes, including two new scenarios: parallel changes and demo downloads.
- The web checks (lint, types, tests) after the last merge.
- CI. The first run failed on the demo sign-in limit (fixed) and on `npm audit` for `tar` in `web/package-lock.json` (check that it is fixed).
- Exploratory testing from the requirements was started but has no report.

## Next steps

1. Run the web checks, rebuild, run the end-to-end tests, get CI green.
2. Repeat the exploratory testing and fix what it finds. Ask the reviewer to check the fixes.
3. Make `docs/media/demo.gif` and `docs/media/board.png` for the README, from fresh demo data.
4. Merge to `main`. Start a clean copy using only the README.
5. Create 3 to 5 `good first issue` tasks, then the release v0.1.0, and check an install from it.
