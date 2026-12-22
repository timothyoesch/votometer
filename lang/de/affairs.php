<?php

return [

    'created' => 'Das Geschäft wurde erfasst.',
    'saved' => 'Die Änderungen wurden gespeichert.',
    'deleted' => 'Das Geschäft wurde gelöscht.',
    'resynced' => 'Das Geschäft wurde aus Curia Vista aktualisiert.',
    'not_imported' => 'Dieses Geschäft wurde von Hand erfasst und kann nicht aus Curia Vista aktualisiert werden.',

    'import' => [
        'done' => 'Das Geschäft wurde importiert.',
        'already_tracked' => 'Dieses Geschäft wird in diesem Arbeitsbereich bereits verfolgt.',
        'not_found' => 'Kein Geschäft mit der Nummer :number gefunden.',
        'invalid_number' => 'Geben Sie eine Geschäftsnummer wie 21.426 ein.',
        'unavailable' => 'Die Parlamentsdaten sind im Moment nicht erreichbar. Versuchen Sie es später noch einmal.',
    ],

    'votes' => [
        'created' => 'Der Entscheid wurde erfasst.',
        'saved' => 'Der Entscheid wurde gespeichert.',
        'deleted' => 'Der Entscheid wurde gelöscht.',
        'types' => [
            'abstimmung' => 'Abstimmung',
            'antrag' => 'Antrag',
        ],
        'statuses' => [
            'geplant' => 'Geplant',
            'eingereicht' => 'Eingereicht',
            'entschieden' => 'Entschieden',
            'zurueckgezogen' => 'Zurückgezogen',
        ],
        'errors' => [
            'status_for_type' => 'Diesen Status gibt es nur bei einem Antrag.',
            'decided_with_result' => 'Mit einem verknüpften Resultat ist der Entscheid entschieden.',
            'author_not_member' => 'Diese Person war am Stichtag der Ratszusammensetzung nicht im :council.',
            'antrag_only' => 'Das gibt es nur bei einem Antrag.',
            'text_invalid' => 'Der Text ist ungültig.',
            'kind_council_only' => 'Minderheitsanträge und Schlussabstimmungen gibt es nur im Rat, nicht in einer Kommission.',
            'committee_council' => 'Die Kommission gehört nicht zu diesem Rat.',
            'committee_not_allowed' => 'Diese Kommission gehört zu keinem Ihrer Kreise oder entscheidet nicht mehr.',
        ],
        'kinds' => [
            'eintreten' => 'Eintreten',
            'detail' => 'Detailberatung',
            'minderheit' => 'Minderheitsantrag',
            'gesamt' => 'Gesamtabstimmung',
            'schluss' => 'Schlussabstimmung',
            'other' => 'Andere',
        ],
        'positions' => [
            'yes' => 'Ja',
            'no' => 'Nein',
        ],
        'majority_rules' => [
            'simple' => 'Einfaches Mehr',
            'absolute_members' => 'Mehrheit aller Mitglieder (Ausgabenbremse)',
        ],
    ],

    'documents' => [
        'added' => 'Das Dokument wurde hinzugefügt.',
        'deleted' => 'Das Dokument wurde gelöscht.',
        'kinds' => [
            'fahne' => 'Fahne',
            'bericht' => 'Kommissionsbericht',
            'faktenblatt' => 'Faktenblatt',
            'other' => 'Anderes',
            'text' => 'Text',
        ],
        // Text documents (D-098).
        'text' => [
            'saved' => 'Gespeichert.',
            'unchanged' => 'Keine Änderungen.',
            'restored' => 'Version :version ist wiederhergestellt.',
            'pinned' => 'Das Dokument ist jetzt das Briefing des Geschäfts.',
            'unpinned' => 'Das Dokument ist nicht mehr das Briefing.',
            'conflict' => ':name hat das Dokument um :time Uhr gespeichert, nachdem Sie mit Bearbeiten begonnen haben. Ihre Fassung wurde nicht gespeichert.',
            'someone' => 'Jemand',
            'invalid' => 'Der Text enthält eine Formatierung, die Votometer nicht speichern kann.',
        ],
    ],

    'labels' => [
        'created' => 'Das Label wurde erstellt.',
        'saved' => 'Das Label wurde gespeichert.',
        'deleted' => 'Das Label wurde gelöscht.',
    ],

];
