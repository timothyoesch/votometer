# Vote count (tally) – rules

Implemented twice, with the same results: `app/Tally/TallyCalculator.php` (server, source of truth) and `resources/js/lib/tally.ts` (instant feedback in the browser). Both run the shared vectors in `tests/Fixtures/tally/vectors.json` (Pest and Vitest). **A rule change always starts with a new vector.**

## Input

- One stance per member on the roster of the vote's `roster_date`: `yes`, `lean_yes`, `abstain`, `lean_no`, `no`, `absent`, `unknown`. Members off the roster are not counted.
- Council size (NR 200, SR 46), majority rule (`simple`, `absolute_members`), our position (`yes`, `no`).
- The presiding member (from `council_presidencies`, D-033).
- **Kommission** (D-106): the roster is the Kommission's members on the roster day, with the substitutes of the Entscheid in place of those they stand in for (`App\Tally\VoteRosters`). The size is the number of its regular members; standing substitutes (function 12) don't count. The presiding member is the one chosen for the Entscheid, else the chair (function 2), else the vice chair (6), as long as they take part themselves. The count runs with `chair_votes`.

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
- **simple with `chair_votes`** (Kommission, GRN Art. 16 Abs. 3, GRS Art. 12 Abs. 3): the presiding member **votes** and is counted like everyone else. On a tie their own stance decides, by the same rules as above (`yes`/`no` always, leanings only for the expected outcome, best/worst case for/against us when undecided). `members` has no extra seat for them.
- **absolute_members** (Ausgabenbremse, Art. 159 Abs. 3 BV): accepted if Ja ≥ ⌊size/2⌋ + 1 (NR 101, SR 24), whatever the turnout. The president votes and is counted like everyone else (Art. 80 ParlG). Vacant seats, absences and abstentions all count against.

## Margin and «knapp»

- **Margin** from our point of view: positive = lead, negative = votes still missing.
    - simple: lead = ours − theirs; missing = theirs − ours + 1 (to win without the president's casting vote).
    - absolute, our position Ja: lead = Ja − threshold + 1; missing = threshold − Ja.
    - absolute, our position Nein: lead = threshold − Ja; missing = Ja − threshold + 1.
- **knapp** (narrow): |margin| ≤ max(2, round(2.5 % of the council)) – NR 5, SR 2, a Kommission 2.

A Kommission has no absolute majority: its Entscheide always use the simple rule.

## Result of a Kommission (D-106)

Only the official totals (Ja, Nein, Enthaltungen) and the outcome; the outcome is entered only on a tie, where the chair decided. There is no per-member comparison and no Trefferquote; the page shows the totals against the expected outcome of the main scenario.

## Comparison with the official result (Phase 6, D-077)

`app/Tally/ResultComparison.php` compares one stance with one official decision. It is pure and tested in `tests/Unit/ResultComparisonTest.php`.

| Expected          | Ja        | Nein      | Enthaltung | absent, excused, present without voting |
| ----------------- | --------- | --------- | ---------- | --------------------------------------- |
| Ja, eher Ja       | hit       | surprise  | deviation  | deviation                               |
| Nein, eher Nein   | surprise  | hit       | deviation  | deviation                               |
| Enthaltung        | deviation | deviation | hit        | deviation                               |
| Abwesend          | deviation | deviation | deviation  | hit                                     |
| Offen, not listed | open      | open      | open       | open                                    |

- **Accuracy** («Trefferquote») = hits ÷ (hits + surprises + deviations), in whole percent. Without a rated member there is none.
- Open members are not rated; their number is shown. The president who doesn't vote and resigned members are not rated either. A president who votes counts like everyone else.
- **Who took part** comes from the official votings, not from the vote's roster. Members of the roster who are not in the result are counted separately.
- **Which majority:** in a comparison the vote's `majority_rule`, on the page of a result its own (D-082).
- **Outcome:** simple = Ja > Nein. Absolute majority = Ja ≥ threshold. A tie doesn't normally appear, because the president's casting vote is recorded as a regular Ja or Nein.
