<?php

return [
    'started' => 'Der Export läuft. Du erhältst eine E-Mail, sobald er bereit ist.',
    'running' => 'Es läuft schon ein Export.',
    'expired' => 'Dieser Export ist abgelaufen. Starte einen neuen.',
    'mail' => [
        'subject' => 'Votometer: Dein Export ist bereit',
        'intro' => 'Der Export deines Arbeitsbereichs ist bereit.',
        'action' => 'Export herunterladen',
        'expires' => 'Der Link gilt :hours Stunden und nur, wenn du angemeldet bist.',
    ],
    'readme' => "Export des Arbeitsbereichs «:workspace» vom :date\n\nJede Tabelle liegt als JSON und als CSV (UTF-8) bei. Die Spalten mit _id verweisen auf die anderen Tabellen; «ratsmitglieder» löst die Personen auf, «mitglieder» die Personen des Arbeitsbereichs.\n\nDokumente: hochgeladene Dateien im Ordner «dokumente», Textdokumente als Markdown (.md) und im Format des Editors (.json).\n\nNicht im Export:\n- Kommissionsinhalte: Kommissions-Entscheide mit ihren Szenarien, Einschätzungen, Kommentaren und Aufgaben.\n- Was im Papierkorb liegt.\n- Die amtlichen Daten des Parlaments selbst (Texte, Ratsmitglieder, Resultate im Detail); sie sind öffentlich.\n",
];
