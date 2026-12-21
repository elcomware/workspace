# 04 · Language on screen

Write for a busy, non-technical person: a small business owner, a project manager, a client. They
should understand every screen without training.

## Every screen answers three questions in its first view

1. **What is this?** A clear title and, when useful, one line of description.
2. **How are things?** The state in words and numbers ("3 invoices overdue, 1.2M F CFA").
3. **What should I do next?** One obvious primary action, and the items that need attention first.

## Rules

| Rule                               | Bad                                               | Good                                                                                                                                       |
| ---------------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Sentence case                      | "ACTION REQUIRED", "Off Track"                    | "Needs a decision", "Off track"                                                                                                            |
| No bare acronyms                   | "CPI 0.98", "KR", "WIP", "VAC", "P×I"             | "Cost: 2% over plan", "key results", "Work in progress limit", "Forecast at finish: 0.36M over budget", "Risk score (likelihood × impact)" |
| Technical terms keep a plain label | "EBITDA"                                          | "Operating profit (EBITDA)" with a `HelpTip`                                                                                               |
| No internal identifiers            | "Member 17", "#4521", "LegacyControlImport"       | "Kofi Agbeko", the record's name                                                                                                           |
| No system words                    | "null", "undefined", "pending_review", "v1" alone | "—" or "Not set", "Waiting for review", "Version 1 (agreed 21 Dec 2026)"                                                                   |
| Say what happened, with a person   | "Record updated"                                  | "Kofi approved the invoice"                                                                                                                |
| Numbers with meaning               | "0.79"                                            | "Schedule: 21% behind plan"                                                                                                                |
| Spell the unit once, cleanly       | "70 % → 100 %"                                    | "from 70% to 100%"                                                                                                                         |
| Buttons say the action             | "Submit", "OK"                                    | "Post entry", "Send to client", "Record payment"                                                                                           |
| Empty states help                  | "No data"                                         | "No invoices yet. Create the first one to bill a client." plus the button                                                                  |
| Errors say how to fix              | "Validation failed"                               | "Debits and credits must be equal. The difference is 5 000 F CFA."                                                                         |
| Confirmations name the consequence | "Are you sure?"                                   | "Reverse this entry? A new entry with opposite amounts will be posted. The original stays in the journal."                                 |

## Domain words

- Keep the official name of a legal or accounting concept, and add a plain explanation the first time
  it appears (`HelpTip`). Example: "Balance sheet: what the company owns and owes on a date."
- For francophone legal terms keep the official French term when users expect it (e.g. "NIF", "RCCM",
  "TVA"), with the plain English meaning in the tooltip ("Tax identification number").
- Account names in a SYSCOHADA chart are shown in the user's language when both are available; the
  account code is always shown next to the name ("411 · Clients").

## Tone

Calm and direct. No exclamation marks, no jokes, no blame ("You entered it wrong"). Short sentences.
