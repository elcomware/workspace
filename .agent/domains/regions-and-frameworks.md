# Regions, accounting frameworks and jurisdiction packs

The company starts in **Togo** and will operate across West Africa (ECOWAS) and later elsewhere.
The app must support several **legal entities** in different countries, each following its own
accounting framework, currency, tax and payroll rules. This file is the business background.

> Everything legal here is a starting point for the software design. Values (rates, codes,
> deadlines) must be confirmed by a qualified accountant in each country before real use. In the
> app, every pack and every value has `verified_at` and `verified_by`; unverified packs show a banner
> "These rules have not been checked by an accountant yet."

## How West African groupings relate

| Grouping          | What it is                                                                                                      | Members relevant to us                                                                                                    |
| ----------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| **ECOWAS**        | Economic community of West African States (12 members since Burkina Faso, Mali and Niger left in January 2025)  | Benin, Cabo Verde, Côte d'Ivoire, The Gambia, Ghana, Guinea, Guinea-Bissau, Liberia, Nigeria, Senegal, Sierra Leone, Togo |
| **UEMOA / WAEMU** | Monetary and economic union; shared currency XOF (F CFA), central bank BCEAO, harmonised VAT and tax directives | Benin, Burkina Faso, Côte d'Ivoire, Guinea-Bissau, Mali, Niger, Senegal, Togo                                             |
| **OHADA**         | Harmonised business law (17 states in West and Central Africa); its accounting act defines **SYSCOHADA**        | In West Africa: Benin, Burkina Faso, Côte d'Ivoire, Guinea, Guinea-Bissau, Mali, Niger, Senegal, Togo                     |

So "ECOWAS" is not one accounting system. Francophone members use SYSCOHADA; anglophone members use
IFRS-based national frameworks; Cabo Verde uses its own framework.

| Country                                                                            | Framework                                | Currency                | Note                                                                                                |
| ---------------------------------------------------------------------------------- | ---------------------------------------- | ----------------------- | --------------------------------------------------------------------------------------------------- |
| Togo, Benin, Côte d'Ivoire, Senegal, Guinea-Bissau (and Burkina Faso, Mali, Niger) | SYSCOHADA (revised, 2017 act)            | XOF                     | Same chart and statements; VAT harmonised by UEMOA directive but rates and other taxes are national |
| Guinea                                                                             | SYSCOHADA                                | GNF                     | OHADA but not UEMOA                                                                                 |
| Nigeria, Ghana, Liberia, Sierra Leone, The Gambia                                  | IFRS / IFRS for SMEs (national adoption) | NGN, GHS, LRD, SLE, GMD | Each has its own tax authority and statutory forms                                                  |
| Cabo Verde                                                                         | SNC (national, IFRS-based)               | CVE                     |                                                                                                     |

## Pack layering (the software design)

Rules are stored as data in **packs**, layered from general to specific. An entity uses the most
specific pack; lookups fall back to the parent.

```
Framework pack   SYSCOHADA-2017        (chart of accounts, statement layouts)
   └ Zone pack     UEMOA               (currency XOF, harmonised VAT structure)
       └ Country pack  TG (Togo)       (tax rates, filing calendar, identifiers; payroll rules later)
Framework pack   IFRS                  (generic IFRS chart template, statement layouts)
   └ Country pack  GH, NG …            (later)
```

Each pack row has: `code`, `kind` (framework | zone | country), `parent_code`, `name`, `version`,
`effective_from`, `effective_to`, `source` (document title and URL), `verified_by`, `verified_at`.
Values inside a pack (accounts, tax rates, filing obligations) are effective-dated too.

An entity can **customise** on top of its pack: add sub-accounts under a pack account (the code must
start with the parent's code, e.g. `5211 Ecobank Lomé` under `521`), rename the display name,
deactivate accounts it does not use. It can never change a pack account's class or category.

## SYSCOHADA essentials (needed for the Togo build)

- **Classes**: 1 durable resources (equity, long-term debt) · 2 fixed assets · 3 inventories ·
  4 third parties (clients, suppliers, staff, state) · 5 cash and treasury · 6 ordinary expenses ·
  7 ordinary income · 8 other (HAO, non-ordinary) items and income tax · 9 management accounting
  (optional, not needed now).
- **Fiscal year**: 12 months, normally the calendar year (1 January to 31 December).
- **Statements (normal system)**: balance sheet (_Bilan_), income statement (_Compte de résultat_),
  cash-flow statement (_Tableau des flux de trésorerie_), notes (_Notes annexes_). A simplified
  "minimal cash system" exists for very small entities; not needed now.
- **Class 4 accounts are shown on the balance sheet by their balance**: a client account with a
  credit balance is a liability (advance received), a supplier with a debit balance is an asset.
- **Mobile money** (T-Money, Flooz) is cash: SYSCOHADA class 5 has an account group for electronic
  money (55). Each wallet is a sub-account the entity adds.
- **Identifiers** on documents and entity records: NIF (tax identification number), RCCM (trade and
  personal property credit register number).
- **Legal forms** (OHADA company law): SA, SAS, SARL (including single-member), SNC, SCS, GIE,
  sole proprietorship.

The starting chart is in [syscohada-core-accounts.csv](syscohada-core-accounts.csv): class headers,
the main two-digit accounts, and the postable accounts the app already needs. Entities add the rest.

## Togo country pack (initial values)

| Item                                                                                       | Value                              | Status                                      |
| ------------------------------------------------------------------------------------------ | ---------------------------------- | ------------------------------------------- |
| Country code / currency                                                                    | TG / XOF                           | fact                                        |
| Tax authority                                                                              | OTR (Office Togolais des Recettes) | fact                                        |
| VAT name                                                                                   | TVA                                | fact                                        |
| VAT standard rate                                                                          | 18%                                | to be verified by an accountant             |
| Other VAT rates, corporate tax, withholding taxes, payroll contributions, filing deadlines | —                                  | **Needs setup**: leave empty, do not invent |
| Fiscal year                                                                                | calendar year                      | per OHADA                                   |

## Do not

- Do not hard-code any rate, threshold or account code in PHP or TypeScript. Read it from the pack.
- Do not invent values for countries or taxes not listed here. Create the pack with empty values and
  status "Needs setup".
- Do not translate official account names by guessing when no translation is given; show the French
  name.
