# Permissions

The server checks every rule. The interface hides what a person cannot do, but this is only for convenience.

| Action | Manager | Designer | Worker |
|---|---|---|---|
| See the board, orders, forecasts and history | yes | yes | yes |
| See the customer contact | yes | yes | yes |
| See the internal note | yes | no | no |
| Create an order, change its plan or due date | yes | no | no |
| Cancel or restore an order | yes | no | no |
| Start or finish a stage, report a delay, put on hold | any stage | `design` stages | `shop` stages |
| Move a stage one step back | yes | no | no |
| Correct the real start and finish of a stage | yes | no | no |
| See the closed days and who changed them | yes | yes | yes |
| Close or open a day | yes | no | no |
| See materials and deliveries | yes | yes | yes |
| Add, change or remove a material | yes | until the stage starts | no |
| Set the day of a delivery | yes | no | no |
| Mark a material as arrived, or take it back | yes | yes | `shop` stages |
| Download files | yes | yes | yes |
| Upload a file or a new version | yes | yes | no |

Hidden fields are also hidden in the history: a worker sees that the internal note changed, but not the text.

## Live channels

| Channel | Who | Carries |
|---|---|---|
| `private-board` | Every signed-in person | Order id and version, or "the calendar changed". No order data |
| `presence-orders.{id}.plan` | Managers | Who has the plan open for editing |

A browser that gets a message asks the API for the order, so hidden fields never travel through a channel. Browsers cannot send their own messages to a channel.

## Signing in

- Email and password, with a limit on attempts.
- One-click demo sign-in exists only when `DEMO_MODE=true`. Otherwise the address answers 404.
- There is no registration. New people are added with a command.
