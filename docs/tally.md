# Vote count (tally) – rules

Implemented twice, with the same results: `app/Tally/TallyCalculator.php` (server, source of truth) and `resources/js/lib/tally.ts` (instant feedback in the browser). Both run the shared vectors in `tests/Fixtures/tally/vectors.json` (Pest and Vitest). **A rule change always starts with a new vector.**

## Input

- One stance per member on the roster of the vote's `roster_date`: `yes`, `lean_yes`, `abstain`, `lean_no`, `no`, `absent`, `unknown`. Members off the roster are not counted.
- Council size (NR 200, SR 46), majority rule (`simple`, `absolute_members`), our position (`yes`, `no`).
- The presiding member (from `council_presidencies`, D-033).

## Counts

| Name                    | Ja                                                              | Nein         |
| ----------------------- | --------------------------------------------------------------- | ------------ |
| **Expected** (headline) | yes + lean_yes                                                  | no + lean_no |
| **Firm**                | yes                                                             | no           |
| **Best case**           | as expected, plus all leaning and open members for our position |              |
| **Worst case**          | as firm, plus all leaning and open members against our position |              |

Shown as: «Erwartet: 98 Ja : 92 Nein (5 Enthaltungen, 6 offen, 4 abwesend) → knapp angenommen · Vorsprung 6 Stimmen».

## Majority rules (D-016)

- **simple** (einfaches Mehr): accepted if Ja > Nein. Abstentions and absences don't count. The president does **not** vote and is shown separately. On a tie the president decides: `yes`/`no` decide always, `lean_yes`/`lean_no` only for the expected outcome; otherwise the result is «Gleichstand – Stichentscheid offen». In the best/worst case an undecided president decides for/against us.
- **absolute_members** (Ausgabenbremse, Art. 159 Abs. 3 BV): accepted if Ja ≥ ⌊size/2⌋ + 1 (NR 101, SR 24), whatever the turnout. The president votes and is counted like everyone else (Art. 80 ParlG). Vacant seats, absences and abstentions all count against.

## Margin and «knapp»

- **Margin** from our point of view: positive = lead, negative = votes still missing.
    - simple: lead = ours − theirs; missing = theirs − ours + 1 (to win without the president's casting vote).
    - absolute, our position Ja: lead = Ja − threshold + 1; missing = threshold − Ja.
    - absolute, our position Nein: lead = threshold − Ja; missing = Ja − threshold + 1.
- **knapp** (narrow): |margin| ≤ max(2, round(2.5 % of the council)) – NR 5, SR 2.
