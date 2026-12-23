# 3. One version number per order

**Problem.** Two people change the same order at once. The second must not silently undo the work of the first.

**Options.**
1. The last one wins.
2. Lock the order while someone edits it.
3. A version number per stage.
4. A version number per order.

**Choice.** Option 4. Every change sends the version the person saw. The server locks the row, compares, and answers 409 with the new order and the list of changes in between. Stages of one order depend on each other, so a change of one stage can make a change of another one wrong; one number for all of them is the safe unit.

Locks (option 2) stay behind when someone closes the laptop.

**Cost.** Two workers who finish different stages of one order in the same second get a conflict that is not a real one. Live updates make this window short, and the second tap works.
