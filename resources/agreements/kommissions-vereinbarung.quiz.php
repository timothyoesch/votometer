<?php

/*
 * Statements and practical cases of the Kommissions-Vereinbarung. They belong
 * to the version in kommissions-vereinbarung.md: changing them means raising
 * that version, so everyone confirms again (D-102).
 */
return [
    'statements' => [
        'Ich erfasse in Votometer nur eigene Erwartungen vor dem Entscheid, nie Inhalte aus einer Kommissionssitzung.',
        'Ich erfasse nicht, wie sich ein Kommissionsmitglied in der Sitzung geäussert oder wie es abgestimmt hat – auch nicht, wenn es mir jemand erzählt.',
        'Nach dem Entscheid erfasse ich nur das offiziell bekannt gegebene Gesamtergebnis.',
        'Ich gebe Inhalte aus einem Kreis nicht an Personen ausserhalb des Kreises weiter.',
        'Stelle ich fest, dass Inhalte gegen diese Regeln erfasst wurden, melde ich es den Inhaber*innen des Arbeitsbereichs.',
    ],
    'cases' => [
        [
            'question' => 'Eine Nationalrätin erzählt Ihnen, wie X in der Kommission gestimmt hat. Was erfassen Sie?',
            'options' => [
                'Die Haltung von X als «Ja» oder «Nein», mit der Quelle «Indirekt».',
                'Einen Kommentar: «X hat in der Kommission zugestimmt.»',
                'Nichts über die Stimme von X.',
            ],
            'correct' => 2,
            'explanation' => 'Wie einzelne Mitglieder in der Kommission abgestimmt haben, ist vertraulich – auch aus zweiter Hand. Es gehört weder in eine Haltung noch in einen Kommentar. Ihre Einschätzung von X bleibt, wie sie vor der Sitzung war.',
        ],
        [
            'question' => 'Eine Woche vor der Sitzung sagt Ihnen ein Kommissionsmitglied im Gespräch, es werde den Antrag unterstützen. Was erfassen Sie?',
            'options' => [
                'Die Haltung «eher Ja» oder «Ja», auf Wunsch mit einem Kontaktprotokoll.',
                'Nichts, weil es um eine Kommission geht.',
                'Die Haltung und nach der Sitzung, ob es tatsächlich so gestimmt hat.',
            ],
            'correct' => 0,
            'explanation' => 'Was Ihnen jemand vor der Sitzung sagt, ist eine Erwartung und darf erfasst werden. Wie die Person in der Sitzung tatsächlich gestimmt hat, gehört nicht in Votometer.',
        ],
        [
            'question' => 'Nach der Sitzung teilt die Kommission mit, sie habe den Antrag mit 14 zu 11 Stimmen angenommen. Was erfassen Sie?',
            'options' => [
                'Welche Mitglieder vermutlich zugestimmt haben, damit die Zählung aufgeht.',
                'Das Gesamtergebnis 14 zu 11.',
                'Nichts, weil das Ergebnis aus der Kommission stammt.',
            ],
            'correct' => 1,
            'explanation' => 'Das offizielle Gesamtergebnis ist öffentlich und darf erfasst werden. Rückschlüsse darauf, wer wie gestimmt hat, nicht.',
        ],
    ],
];
