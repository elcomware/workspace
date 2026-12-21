# How to review a builder's work

For the reviewer: a fresh Claude session, Codex, or any agent the owner asks to review. Read
`AGENTS.md`, `.agent/README.md`, 03–07 and `board/README.md` first. Follow "Lean work": one review
pass, a few screenshots, no polling.

## A. Dot's pull requests (GitHub lane)

1. **Find it.** Run `gh pr list --repo elcomware/workspace`. Note the pull request number `N` and
   its task. Read the task file and the report `.agent/board/reports/<task>.md` on its branch.
2. **GitHub checks must be green.** Run `gh pr checks N`. If any is red, comment "Checks are red:
   <step>", leave it, and stop. Dot fixes its own red checks.
3. **Read the change.** Run `gh pr diff N`. Look for breaks of the rules in AGENTS.md and `.agent/`:
    - modules importing each other;
    - custom buttons, cards, colours or dates;
    - hard-coded user-visible text (see 04, "Two languages");
    - native selects;
    - files over about 400 lines;
    - changes to `.github/workflows/`, `.env*` or lock files;
    - migrations that are not additive;
    - invented legal or accounting values.
4. **Try it on the owner's machine.**
    - The working copy must be clean (`git status`). Then run `gh pr checkout N`.
    - If `composer.json` or `package.json` changed, run `composer install` / `npm ci`.
    - If there are new migrations and they are additive, run `php artisan migrate` (never
      `migrate:fresh` on `elcomware`).
    - Start the app if it is not running: `composer dev`, or `php artisan serve` plus `npm run dev`.
    - Take screenshots of the screens the task names only, with `scripts/agent/screenshot.mjs`
      (`WIDTHS=1440,390`), into `storage/agent-review/<task>/`. Look at the 1440 light and 390
      light images, plus one dark image.
    - Do not rerun the checks GitHub already ran. Run a local check only to confirm a doubt.
5. **Answer in the pull request**, once:
    - **Fixes needed:**
      `gh pr comment N --body "Changes requested: <numbered list: what is wrong, where (file or screen), what good looks like>"`. (Dot commits with the owner's own GitHub account, and GitHub does not allow approving or requesting changes on your own pull request, so use comments.)
    - **Accepted:** `gh pr comment N --body "Accepted: <one line>"`, then
      `gh pr merge N --merge`.
6. **Go back to `main`:** `git checkout main && git pull --ff-only`. If the branch added
   migrations that are already applied, leave them. They are on `main` now.
7. **Update** `.agent/tasks/README.md`: the task's status (accepted or in fixes).

## B. Local builders (board lanes)

Same idea, but through the files:

- read `reports/<task>.md` and the lane's `from-builder.md`;
- run the ten checks from 06 once;
- look at the screenshots;
- post a numbered message in `to-builder.md` and set `STATUS.md` (`changes-requested` or
  `accepted`).

## What a good review message looks like

- Plain words, numbered, one problem per item. Say where (file or screen) and what good looks like.
- Short praise for what is right, so it is kept.
- Owner-only decisions (legal values, structure, money) are not decided by the reviewer. List them
  as "for the owner".
