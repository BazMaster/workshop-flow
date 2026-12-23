# 5. Every change of an order goes through one class

**Problem.** Each change needs five steps: lock the order, compare the version, change it, write history, tell the open browsers. Forgetting one in one place is easy to do and hard to notice.

**Options.**
1. Repeat the steps in every controller.
2. Hidden hooks: model events that write history by themselves.
3. One class, `ChangeOrder`, that takes the change as a function.

**Choice.** Option 3. The steps are visible in one method of about 40 lines, and a new action cannot skip them. The history gets words such as "delayed because the blade broke", which model events do not know.

The live message is sent after the database transaction. If Reverb is down, the change is still saved and the error is logged.

**Cost.** All changes of one order run one after another. For one workshop that is what we want.
