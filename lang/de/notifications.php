<?php

return [
    'mail' => [
        'mention' => [
            'subject' => 'Votometer: Neue Erwähnung',
            'intro' => ':name hat Sie in einem Kommentar erwähnt.',
        ],
        'reply' => [
            'subject' => 'Votometer: Neue Antwort',
            'intro' => ':name hat auf Ihren Kommentar geantwortet.',
        ],
        'where' => 'Geschäft: :where',
        'link_only' => 'Den Inhalt sehen Sie in Votometer.',
        'open' => 'In Votometer öffnen',
        'preferences' => '[Benachrichtigungen einstellen](:url)',
    ],
    'digest' => [
        'subject' => 'Votometer: Ihre Tageszusammenfassung',
        'intro' => 'Das ist seit der letzten Zusammenfassung in «:workspace» neu.',
        'sections' => [
            'changes' => 'Neues aus dem Parlament',
            'people' => 'Kommentare zu Ihren Ratsmitgliedern',
            'followed' => 'Kommentare in Geschäften, denen Sie folgen',
        ],
        'contact' => ':author hat einen Kontakt protokolliert',
        'link' => 'öffnen',
        'more' => '… und :count weitere',
        'open' => 'Arbeitsbereich öffnen',
    ],
    'saved' => 'Die Benachrichtigungen sind gespeichert.',
    'following' => 'Sie folgen diesem Geschäft.',
    'unfollowed' => 'Sie folgen diesem Geschäft nicht mehr.',
];
