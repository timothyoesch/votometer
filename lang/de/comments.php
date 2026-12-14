<?php

return [

    'invalid_body' => 'Der Kommentar ist leer oder enthält nicht unterstützte Inhalte.',
    'invalid_subject' => 'Der Kommentar gehört zu einem unbekannten Objekt.',
    'invalid_parent' => 'Auf diesen Kommentar kann nicht geantwortet werden.',
    'invalid_vote' => 'Diese Abstimmung gehört nicht zu diesem Geschäft.',
    'contact_needs_person' => 'Ein Kontaktprotokoll gehört zu einem Ratsmitglied.',
    'cannot_assess' => 'Sie können die Haltung in dieser Abstimmung nicht ändern (fehlende Berechtigung oder gesperrtes Szenario).',

    'kinds' => [
        'note' => 'Notiz',
        'contact_log' => 'Kontaktprotokoll',
    ],

    'channels' => [
        'conversation' => 'Gespräch',
        'phone' => 'Telefon',
        'email' => 'E-Mail',
        'lobby' => 'Wandelhalle',
        'event' => 'Anlass',
        'other' => 'Andere',
    ],

    'mail' => [
        'subject' => 'Sie wurden in Votometer erwähnt',
        'intro' => ':name hat Sie in einem Kommentar erwähnt.',
        'action' => 'Kommentar ansehen',
    ],

];
