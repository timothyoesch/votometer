<?php

return [
    'lookup' => [
        'invalid' => 'Gib eine Geschäftsnummer ein, z. B. 21.426.',
    ],
    'result' => [
        'title' => 'Resultat',
    ],
    'people' => [
        'title' => 'Ratsmitglieder',
    ],
    'search' => [
        'title' => 'Geschäft suchen',
    ],
    'meta' => [
        'search' => 'Jedes Geschäft des Bundesparlaments nachschlagen: Texte, Verlauf und alle Resultate, mit dem Stimmverhalten jedes Ratsmitglieds.',
        'affair' => ':number :title. Status: :status. Texte, Verlauf und alle Resultate aus dem Parlament.',
        'result' => 'Resultat zu :number :title: :yes Ja, :no Nein. Wie jedes Ratsmitglied gestimmt hat, nach Fraktion und Kanton.',
        'people' => 'Alle Mitglieder von Nationalrat und Ständerat, mit ihrem Abstimmungsverhalten und ihren Interessenbindungen.',
        'person' => ':name, :council: Abstimmungsverhalten in dieser Legislatur und Interessenbindungen.',
    ],
    'subscribe' => [
        'sent' => 'Wir haben dir eine E-Mail geschickt. Bestätige darin das Abonnement.',
    ],
    'mail' => [
        'confirm' => [
            'subject' => 'Votometer: Abonnement bestätigen',
            'intro' => 'Du möchtest über Änderungen am Geschäft :affair informiert werden.',
            'action' => 'Abonnement bestätigen',
            'ignore' => 'Wenn du das nicht warst, ignorier diese E-Mail. Ohne Bestätigung löschen wir deine Adresse nach sieben Tagen.',
        ],
        'changed' => [
            'subject' => 'Votometer: Neues zum Geschäft :number',
            'intro' => 'Beim Geschäft :affair hat sich etwas geändert:',
            'action' => 'Geschäft öffnen',
        ],
        'unsubscribe' => '[Abonnement beenden](:url)',
    ],
];
