<?php

return [

    'invalid_body' => 'Der Kommentar ist leer oder enthält nicht unterstützte Inhalte.',
    'invalid_subject' => 'Der Kommentar gehört zu einem unbekannten Objekt.',
    'invalid_parent' => 'Auf diesen Kommentar kann nicht geantwortet werden.',
    'invalid_vote' => 'Dieser Entscheid gehört nicht zu diesem Geschäft.',
    'contact_needs_person' => 'Ein Kontaktprotokoll gehört zu einem Ratsmitglied.',
    'cannot_assess' => 'Du kannst die Haltung in diesem Entscheid nicht ändern (fehlende Berechtigung oder gesperrtes Szenario).',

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
        'subject' => 'Du wurdest in Votometer erwähnt',
        'intro' => ':name hat dich in einem Kommentar erwähnt.',
        'action' => 'Kommentar ansehen',
    ],

    'committee_stance_elsewhere' => 'Eine Haltung zu einem Kommissions-Entscheid erfasst du nur auf dessen Seite, und von dort nur für ihn.',
];
