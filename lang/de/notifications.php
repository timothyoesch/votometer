<?php

return [
    'mail' => [
        'mention' => [
            'subject' => 'Votometer: Neue Erwähnung',
            'intro' => ':name hat dich in einem Kommentar erwähnt.',
        ],
        'reply' => [
            'subject' => 'Votometer: Neue Antwort',
            'intro' => ':name hat auf deinen Kommentar geantwortet.',
        ],
        'where' => 'Geschäft: :where',
        'link_only' => 'Den Inhalt siehst du in Votometer.',
        'open' => 'In Votometer öffnen',
        'preferences' => '[Benachrichtigungen einstellen](:url)',
    ],
    'digest' => [
        'subject' => 'Votometer: Deine Tageszusammenfassung',
        'intro' => 'Das ist seit der letzten Zusammenfassung in «:workspace» neu.',
        'sections' => [
            'changes' => 'Neues aus dem Parlament',
            'people' => 'Kommentare zu deinen Ratsmitgliedern',
            'followed' => 'Kommentare in Geschäften, denen du folgst',
        ],
        'contact' => ':author hat einen Kontakt protokolliert',
        'link' => 'öffnen',
        'more' => '… und :count weitere',
        'open' => 'Arbeitsbereich öffnen',
    ],
    'saved' => 'Die Benachrichtigungen sind gespeichert.',
    'following' => 'Du folgst diesem Geschäft.',
    'unfollowed' => 'Du folgst diesem Geschäft nicht mehr.',
];
