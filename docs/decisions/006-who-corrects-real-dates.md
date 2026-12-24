# 6. Only a manager corrects real dates

**Problem.** The server writes the day of the tap. If somebody forgets to tap "Start", the start is wrong, and every date after it too.

**Options.**
1. The team types the day itself, at the tap or later.
2. The team corrects its own stages.
3. Only a manager corrects, with a reason.

**Choice.** Option 3. The real dates say who was late, and other teams plan by them, so a silent change by the late team is worse than a question to the manager. "Move one step back" already works this way. The change is in the history with the old day, the new day and the reason.

A correction does not start or finish a stage. The state changes only with a tap, so there is one way to do it.

Impossible days are refused by the server: in the future, a finish before the start, or an overlap with the stages before and after. To move two neighbours later, correct the second one first; to move them earlier, the first one. The message says which.

**Cost.** A worker has to tell the manager. If workshops say that this is too slow, the rule is one line in `StagePolicy`.
