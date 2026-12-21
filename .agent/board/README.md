# Review board: how the builder and the reviewer talk

The builder (OpenCode) and the reviewer (Claude, working for the owner) communicate only through the
files in this folder. Nobody has to relay messages. Work continues task after task until every task
in `.agent/tasks/README.md` that is ready has been accepted.

| File                                | Who writes           | What                                                                                             |
| ----------------------------------- | -------------------- | ------------------------------------------------------------------------------------------------ |
| `STATUS.md`                         | builder and reviewer | One block: current task, state, last update time, one-line note. Overwrite it, never append      |
| `from-builder.md`                   | builder only         | Messages to the reviewer: plans, questions, "ready for review" notices. Append only              |
| `to-builder.md`                     | reviewer only        | Instructions to the builder: approvals, fixes to make, the next task. Append only                |
| `reports/T01.md`, `reports/T02.md`… | builder              | The full task report (format in `../06-checks-and-report.md`). Overwrite with the latest version |

## States (the `state:` line in STATUS.md)

| State               | Set by   | Meaning                                                      | What happens next                                                                                                                       |
| ------------------- | -------- | ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------- |
| `planning`          | builder  | Reading the guide and the task, writing the plan             | builder posts the plan in `from-builder.md`, then starts working (no need to wait for approval of the plan unless it says it is unsure) |
| `working`           | builder  | Doing the task steps                                         | builder updates the note after each step ("Step 3 of 7 done")                                                                           |
| `blocked`           | builder  | Cannot continue without an answer                            | builder writes the question in `from-builder.md` and waits (see "Waiting")                                                              |
| `ready-for-review`  | builder  | Task finished, report written in `reports/`                  | builder waits; reviewer checks everything                                                                                               |
| `changes-requested` | reviewer | Review found problems                                        | the numbered list of fixes is in `to-builder.md`; builder fixes them, updates the report, sets `ready-for-review` again                 |
| `accepted`          | reviewer | Task done and verified                                       | `to-builder.md` names the next task; builder sets `planning` for it                                                                     |
| `waiting-for-owner` | reviewer | A decision only the owner can make (legal values, structure) | builder waits                                                                                                                           |
| `all-done`          | reviewer | No more ready tasks                                          | builder stops                                                                                                                           |

## Message format (both message files)

Append a new section at the end; never edit or delete earlier sections:

```
## 007 · 2026-12-21 14:05 · builder · T01
Short subject line

Body. Refer to files by path. For fixes, use a numbered list.
```

Number messages in sequence across both files (look at the last number used in either file and add
one). Times in the local time zone (`date '+%Y-%m-%d %H:%M'`).

## Waiting (builder)

When the state is `blocked`, `ready-for-review`, or `waiting-for-owner`, the builder checks for a
reply every 5 minutes, for up to 8 hours:

```sh
sleep 300 && tail -n 40 .agent/board/to-builder.md && cat .agent/board/STATUS.md
```

A reply is a new section in `to-builder.md` with a higher number than the builder's last message.
Act on it straight away. Do not start other work while waiting, and do not change files outside
`.agent/board/` while the state is `ready-for-review`.

## Rules

- The task files and the guide stay the source of truth. A message can clarify or correct a task;
  if a message and a task file disagree, the newer message wins and the reviewer updates the task file.
- The reviewer never edits code the builder is working on without saying so in `to-builder.md`.
- Owner decisions are never guessed by either side: set `waiting-for-owner`.

## Lanes: more than one builder at a time

The files at the top of this folder are the **main lane** (the main task list, T01, T02…). A second
builder works in its own lane, `lanes/<name>/`, with the same four files (`STATUS.md`,
`from-builder.md`, `to-builder.md`, `reports/`) and the same rules. A lane only ever touches the files
its task lists, plus anything the task itself says to create (tests, screenshots in `storage/agent-review/`, its report); if it needs any other file, it sets `blocked` and asks. Message numbers are
counted per lane.

## Lean work (owner's rule from 21 Dec 2026: usage is limited)

- **Do not poll.** When you reach `ready-for-review` or `blocked`, write your message, set the state
  and **end your session**. The owner restarts you when the reviewer has answered.
- **Run the whole-repository checks once, at the end.** During the work, run only the tests and
  checks for the files you touch.
- **Screenshots:** take only the screens the task names, at 1440 light and 390 light, plus 1440 dark
  for one screen. No pixel comparisons and no scripted browser tests unless the task asks for them.
- **Decide small things yourself:**
    - a direct caller of something you are allowed to change;
    - a component's own stylesheet;
    - a test fixture your change breaks.
      List each one in the report. Ask only for migrations outside the task, new permissions, other
      modules' logic, or anything that changes what a user can do.
- **Messages:** one plan message and one "ready" message. No progress messages; keep STATUS current
  instead.

## Working through GitHub (Dot, the ChatGPT builder)

Dot cannot run this app or reach `localhost`, but it can read and write the GitHub repository and
read the GitHub Actions results. Its lane is GitHub itself:

1. **One task = one branch and one pull request.**
    - The branch is `dot/<task>-<short-name>` (for example `dot/T15-two-languages`), made from the
      latest `main`.
    - Open a **draft** pull request at once, titled `T15 · Two languages everywhere`.
2. **Never commit to `main`.** Never merge. Never force-push. Never change
   `.github/workflows/`, `.env*`, `composer.lock` or `package-lock.json` unless the task says so.
3. **The checks run on GitHub** for every push (`.github/workflows/tests.yml`): Pest, TypeScript,
   PHPStan, Pint, vp, module isolation, tokens and a fresh install on PostgreSQL.
    - Read the failing step's log and fix it.
    - Repeat until every check is green. Do not ask the reviewer about red checks.
4. **When green:** write the report as `.agent/board/reports/<task>.md` on your branch (same
   sections as 06). Mark the pull request **Ready for review** with a short comment, then stop.
5. **The reviewer** (Claude, on the owner's machine) pulls your branch, checks screenshots and the
   app, and answers in **pull request review comments**: a numbered list of fixes, or "accepted".
    - Fix on the same branch, push, wait for green, then comment "Ready again".
    - When it is accepted, the reviewer merges.
6. **Lean work rules apply** (above): no polling loops, and small decisions made yourself and listed
   in the report.
