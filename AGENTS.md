# Instructions for coding agents

Every agent working in this repository (OpenCode, Codex, Claude, Antigravity or any other) follows the
guide in [.agent/](.agent/README.md). Read it before you change anything.

Start here: **[.agent/README.md](.agent/README.md)**

The short version, in case you read nothing else:

1. Modules never import each other. Share data through interfaces in `app/Contracts`.
2. Use the shared components in `resources/js/components/design-system/`. Never write your own button, card,
   table, date format or colour.
3. Write for a non-technical person. Plain words, sentence case, no unexplained acronyms.
4. Never run `migrate:fresh` or `db:wipe` on the database `elcomware`.
5. Never commit on your own, and never commit to `main`. Dot (the ChatGPT builder) commits only on its own `dot/...`
   branches through pull requests; see "Working through GitHub" in `.agent/board/README.md`. Never build or
   install anything inside `docs/`.
6. Run every check on the whole repository and paste the real output. Never claim a check passed
   that you did not run.
