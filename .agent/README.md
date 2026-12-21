# Agent guide: start here

This folder is the single source of truth for how work is done in this repository. Every agent follows
it, so the whole app looks, reads and behaves the same no matter who built a screen.

## Read in this order

| File                                               | What it tells you                                                       |
| -------------------------------------------------- | ----------------------------------------------------------------------- |
| [01-project.md](01-project.md)                     | The stack, where things are, how to run the app, logins, databases      |
| [02-architecture.md](02-architecture.md)           | Modules, contracts, how backend code is organised, database rules       |
| [03-design-system.md](03-design-system.md)         | Tokens, colours, the chiselled look, the shared components you must use |
| [04-language.md](04-language.md)                   | How to write every word on screen                                       |
| [05-screen-patterns.md](05-screen-patterns.md)     | Ready-made layouts for workspaces, lists, panels, dashboards, forms     |
| [06-checks-and-report.md](06-checks-and-report.md) | The checks to run, screenshots, and the report you hand back            |
| [07-mistakes-to-avoid.md](07-mistakes-to-avoid.md) | Things the owner already rejected. Do not repeat them                   |
| [domains/](domains/)                               | Business knowledge (accounting, tax, regions)                           |
| [tasks/](tasks/)                                   | The task you were given. Do only that task                              |
| [board/](board/README.md)                          | Status, reports and messages between you and the reviewer               |

## How to work on a task

1. Read every file above, then the task file you were given in `tasks/`.
2. Before writing code, write a short plan in your first message: the files you will create or change,
   in the order you will do them. Keep to the task's steps and their order.
3. Do one step at a time. After each step run the checks listed for that step. Do not start the next
   step while the current one fails.
4. When you are unsure, look for an existing example in the code (each file in this guide names good
   examples) and copy its pattern. Do not invent a new pattern.
5. When something in the task is impossible or unclear, stop and write the question in your report.
   Do not guess, and do not quietly do something different.
6. Finish with the report described in [06-checks-and-report.md](06-checks-and-report.md).

All communication with the reviewer goes through the review board in [board/](board/README.md):
status, questions, reports and the reviewer's instructions. Read `board/README.md` before you start
and check `board/to-builder.md` for your instructions.

## Hard rules (breaking any of these makes the work unusable)

- Modules never import another module's classes, components or CSS. See [02-architecture.md](02-architecture.md).
- Never run `php artisan migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe` against the
  database `elcomware`. Fresh installs happen only on `elcomware_freshcheck`.
- Migrations are additive. Never edit a migration that has already run; add a new one.
- Never commit, push or create branches.
- Never build, install or write inside `docs/` (it holds read-only reference material).
- Never invent legal, tax, payroll or accounting values (rates, thresholds, account codes, deadlines).
  Use only the values written in `domains/` or the task file. Anything else is left empty and marked
  "Needs setup".
- Never delete user data or files to make a check pass.
- Never write `@ts-ignore`, `@ts-expect-error`, `@phpstan-ignore`, `eslint-disable`, or casts whose only
  purpose is to silence a checker. Fix the cause.
- Never claim a check passed unless you ran it on the whole repository in this session and pasted its
  final lines.
