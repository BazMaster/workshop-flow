# Domain

Workshop Flow is for a small manufacturer that builds things to order: 5 to 30 people, 10 to 60 open orders. The demo company is **Alder & Finch Workshop**, an invented maker of shop counters, signs and display stands. All its people, customers and orders are invented.

## The problem

Every order is a chain of stages done by different people. When one stage slips, the later ones slip too, but the new date often lives in one person's head. The customer hears about it last.

Workshop Flow keeps one chain per order. A late stage moves everything that depends on it, and everyone sees the new finish date at once.

## Words

| Word | Meaning |
|---|---|
| **Order** | One job for one customer, with a promised date |
| **Stage** | One step of an order, done by one team, measured in whole working days |
| **Dependency** | "Painting starts after Cutting is finished." Only between stages of one order |
| **Team** | Who does the stage: `office`, `design` or `shop` |
| **Due date** | The date promised to the customer. It changes only when a manager changes it |
| **Forecast** | The finish date calculated from the current state: the latest finish of all stages. Nobody types it |
| **Baseline** | The forecast saved once, when the stage is added. Later edits and delays never change it, so it shows how far a stage has moved |
| **Delay** | Extra working days added to a stage in progress, always with a reason |
| **Hold** | "Cannot start before this date", set for a stage that has not started, always with a reason |
| **Material** | A thing that a stage needs before it can start: a name, and maybe a quantity and a day on which it is expected |
| **Closed day** | A day when the workshop does not work: Saturday, Sunday, or a day that a manager closed on the "Closed days" page |

## People

| Role | Who it is | Works on |
|---|---|---|
| Manager | Takes orders, agrees dates with customers, plans | Every team's stages |
| Designer | Measures, draws, prepares production files | `design` stages |
| Worker | Cuts, welds, paints, assembles, delivers | `shop` stages |

What each role may do is listed in [permissions.md](permissions.md).

## Order

An order has a number (`WF-1001`), a title, a customer, a start date, a due date and at least one stage. It may have a customer contact (person, phone, delivery address) and an internal note that only managers see.

An order is **active**, **completed** (all stages are done) or **cancelled**. A cancelled order is read-only and has no forecast. After a manager restores it, the dates are calculated from today.

The start date may be in the past. Work that has not started is still planned from today.

## Stage

A stage is **to do**, **in progress** or **done**.

- A stage is **ready** when it is to do and all stages it depends on are done. Otherwise it is **waiting**.
- Only a ready stage can be started, even before its planned date. Only a stage in progress can be finished.
- The server writes the real start and finish days: the day of the tap.
- **Late before the start** ("the steel comes on Friday"): the team puts the stage on hold until a date.
- **Late during the work** ("the blade broke"): the team reports a delay in days. A new report replaces the number: "2 days" corrected to "3 days" means 3, not 5. Zero removes the delay.
- A manager can also set "not before" in the plan, for example an installation day agreed with the customer. The later of "not before" and the hold is used.
- **Wrong tap:** a manager moves the stage one step back. This is refused if a dependent stage has started. Back to "to do" clears the real start and the delay; back to "in progress" clears the real finish.
- **Forgotten or late tap:** a manager corrects the real days, always with a reason. A forgotten "Start" is tapped first and corrected then: a correction changes when the work happened, not whether it happened. The days cannot be in the future, the finish cannot be before the start, and the stage cannot start before the stages it depends on were finished or finish after the next one started. The same day is fine. A reported delay stays as it is.
- **Rework:** if the customer rejects a drawing or a painted panel is damaged, the manager adds a new stage ("Redraw") and links it. The finished stage stays finished, because it did happen.

## Changing the plan of a running order

- Done stages are locked.
- A stage in progress can change only its duration.
- Only a stage that is to do can be removed, and not while another stage depends on it.
- A new stage in a completed order makes the order active again.

## How dates are calculated

A stage takes whole working days. A one-day stage starts and finishes on the same day. The next stage starts on the next working day.

| State of the stage | Start | Finish |
|---|---|---|
| Done | Real start | Real finish |
| In progress | Real start | Start + duration + delay, but not earlier than today |
| To do | The latest of: order start, "not before", hold, the last delivery of its materials, the working day after the last dependency finishes, today | Start + duration |

- A calculated day never lands on a closed day: it moves to the next working day.
- A real day may be a closed day. Work started on Saturday counts its duration from Monday. If it is finished on Saturday, that date stands and the next stage starts on Monday.
- Closing or opening a day moves the forecasts of all orders at once, also of completed ones: their lateness is counted in working days. Orders do not get a new version for it, so an open form does not get a conflict. Who closed or opened which day is recorded on the "Closed days" page.
- "Today" is the date in the workshop's time zone.
- "Today" matters: if nobody touches a stage, its forecast moves every day. Silence does not hide a delay.
- If a stage finishes early, the later ones move earlier.
- An order is **late** when the forecast is after the due date. Lateness is counted in working days.
- Dependencies must not form a circle. The error names the stages in the circle.
- A typed date must be within three years of today. A wrong year would stretch the board for everybody. An older order can still be edited.

### Example

Order starts Monday 2 March 2026. Due date: Wednesday 11 March. On Wednesday 4 March, Drawing is done and both Cutting and Sign lettering are in progress. Then the shop reports a delay.

| Stage | Depends on | Days | Plan | After "Cutting: 2 days late" |
|---|---|---|---|---|
| Drawing | | 2 | Mon 2 – Tue 3 | Mon 2 – Tue 3 |
| Cutting | Drawing | 2 | Wed 4 – Thu 5 | Wed 4 – **Mon 9** |
| Sign lettering | Drawing | 3 | Wed 4 – Fri 6 | Wed 4 – Fri 6 |
| Painting | Cutting | 2 | Fri 6 – Mon 9 | **Tue 10 – Wed 11** |
| Assembly | Painting, Sign lettering | 1 | Tue 10 | **Thu 12** |

Forecast: Tuesday 10 March becomes Thursday 12 March, one working day late. Sign lettering does not move, because it does not depend on Cutting.

## Materials

"The hinges come on Monday" is a reason for a late order like any other. A stage has a list of what it needs, when it comes and whether it is here. This is a separate module: with `WORKSHOP_MATERIALS=false` its pages and addresses are gone and the dates ignore it, but its data stays.

| State | When |
|---|---|
| No date | Nobody knows yet when it comes |
| Expected | It comes today or later |
| Late | The day has passed and nobody has marked it |
| Arrived | Somebody marked it: who and when is kept |

- **The date** is the first day on which the material can be used. While it has not arrived, the stage starts no earlier than that day, or on the next working day if the workshop is closed.
- **Without a date** nothing is invented: the forecast uses what is known and is marked "Not confirmed".
- **A late material** moves the stage with today, every day, until somebody marks it or sets a new date.
- **Work that has started** is not moved by materials any more.
- **Starting is never forbidden.** The person sees what is not marked and chooses "Everything is here, start" or "Start without this". The history keeps what was missing.
- "Arrived" can be taken back. Then the old date counts again.
- The date is a fact about the material. It is not written into "not before" or the hold; the latest of all of them is used.
- One delivery for several orders is marked in all of them or in none. If one order has changed in the meantime, the answer names it.
- The list of a done stage is locked, except for "arrived". If a stage is removed from the plan, its list goes with it, after a question.
- A pasted list is only read, never guessed: "Bolt M8x40 100" is a question until a person says that 100 is the quantity.

In the example above, hinges for Assembly that come on Friday 13 March move Assembly and the finish to that day. Nothing else moves.

## Files

A file belongs to an order: a drawing, a cutting file, a photo of the place. A changed drawing is uploaded as a new version of the same file. Old versions stay available, and the newest one is marked. "Newest" does not mean "approved by the customer".

## History

Every business change is recorded: who, what, when, the old and new values, and the forecast before and after. History cannot be edited or deleted.

## Two people at once

Each order has a version number that grows with every change. A change must name the version the person was looking at. If the order has changed since then, the server refuses, says who changed what, and nothing is overwritten. An open form keeps the version it was opened with, even if a live update arrives.

## What this model leaves out

- **Capacity.** Two orders can plan the same machine for the same day.
- **Parts of a day**, overtime and shifts.
- **Overlapping stages**, for example painting the first half while the second half is being cut. Split the stage in two instead.
- **Drying longer than a night or a weekend.** Shorter drying is already covered, because the next stage starts on the next working day. For longer drying add a stage.
- **Fixed appointments.** "Not before" does not reserve a day: a late stage can still push an installation past it.
- **People.** Work goes to a team, not to a named person.
- **Stock.** A material is a line of a stage: there is no catalogue, no "how many are left" and no reservation.
- Prices, invoices and suppliers.
