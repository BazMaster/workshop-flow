# 1. The forecast is calculated, not stored

**Problem.** Dates depend on the stages and on today. An unfinished stage that nobody touches moves by a day every day.

**Options.**
1. Store the dates and recalculate them on every change and every night.
2. Store only facts (real dates, durations, delays) and calculate the dates on every read.

**Choice.** Option 2. The calculation is a pure function of stages, calendar and today. A board of 60 orders with 8 stages is a few hundred additions, so speed is not a concern.

Two dates are stored because they are facts: the baseline, saved when the stage is added, and the forecast before and after each change, saved in the history.

**Cost.** The database cannot sort or filter by forecast. The board sorts in memory, which is fine for one workshop but not for tens of thousands of open orders.
