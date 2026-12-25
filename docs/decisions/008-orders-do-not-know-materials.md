# 8. Materials know the orders, the orders do not know materials

**Problem.** A delivery date must move a stage. The easy way is to read materials inside the calculation of dates, but then orders, dates and materials become one piece, and a workshop that does not need materials cannot turn them off.

**Options.**
1. The module writes the delivery date into "not before" of the stage.
2. Orders send events, and the module changes the forecast afterwards.
3. Orders ask a question through an interface, and the module answers it.

**Choice.** Option 3. `Orders\StageNeeds` asks "until when does this stage wait, and is a date missing?". Only `Orders\Forecast` asks it. Without the module the answer is always "nothing". The calculator in `Scheduling` did not change: it gets one more date in the latest of "not before" and hold.

With option 1 the program would overwrite what the manager typed, and could not say why the stage waits. With option 2 two parts would calculate dates.

Changes of materials go through `ChangeOrder` ([decision 5](005-one-class-changes-orders.md)), so they have versions, history and live updates like everything else. One delivery for several orders takes the locks from the lowest order number, so two people cannot wait for each other in a circle.

The state ("late", "expected") is calculated from the dates and today, like the forecast ([decision 1](001-forecast-is-calculated.md)).

**Cost.** One more interface to explain. The words for the history (`materials.arrived`) are in the common list of `Audit\Action`, because the history has one list of actions; they name no class of the module. Going back to v0.2 after materials were used needs the backup.
