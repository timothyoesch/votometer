<?php

return [
    'users' => [
        'singular' => 'Benutzer*in',
        'plural' => 'Benutzer*innen',
        'fields' => [
            'name' => 'Name',
            'email' => 'E-Mail-Adresse',
            'organisation' => 'Organisation',
            'is_super_admin' => 'Super-Admin',
            'is_super_admin_help' => 'Super-Admins verwalten Benutzer*innen, Organisationen und Arbeitsbereiche. Sie sehen keine Inhalte der Arbeitsbereiche.',
            'two_factor' => '2FA',
            'status' => 'Status',
            'created_at' => 'Erstellt am',
        ],
        'status' => [
            'active' => 'Aktiv',
            'deactivated' => 'Deaktiviert',
            'not_activated' => 'Nie angemeldet',
        ],
        'filters' => [
            'deactivated' => 'Deaktiviert',
        ],
        'actions' => [
            'deactivate' => 'Deaktivieren',
            'deactivate_description' => 'Die Person wird sofort abgemeldet und kann sich nicht mehr anmelden. Ihre Mitgliedschaften und Einträge bleiben erhalten.',
            'reactivate' => 'Reaktivieren',
            'send_password_reset' => 'Link zum Zurücksetzen des Passworts senden',
            'copy_activation_link' => 'Aktivierungslink kopieren',
            'copy_activation_link_description' => 'Für Konten, die nie verwendet wurden, falls die E-Mail nicht ankommt. Der Link gilt 7 Tage, wird nur jetzt angezeigt und ersetzt einen früher kopierten. Gib ihn nur der Person selbst weiter.',
        ],
        'notifications' => [
            'deactivated' => 'Benutzer*in deaktiviert.',
            'reactivated' => 'Benutzer*in reaktiviert.',
            'activation_link' => 'Aktivierungslink für :email',
            'activation_link_body' => 'Gültig bis :date. Er wird nur jetzt angezeigt.',
            'activation_link_copy' => 'Link kopieren',
            'already_activated' => 'Dieses Konto wurde bereits verwendet. Sende stattdessen einen Link zum Zurücksetzen des Passworts.',
        ],
    ],

    'organisations' => [
        'singular' => 'Organisation',
        'plural' => 'Organisationen',
        'fields' => [
            'name' => 'Name',
            'kind' => 'Art',
            'users_count' => 'Benutzer*innen',
        ],
    ],

    'workspaces' => [
        'singular' => 'Arbeitsbereich',
        'plural' => 'Arbeitsbereiche',
        'delete_description' => 'Der Arbeitsbereich wird sofort und endgültig gelöscht, mit allen Inhalten, Dateien, Mitgliedschaften und Einladungen. Das Protokoll behält einen Eintrag ohne Inhalte.',
        'cancel_deletion' => 'Löschung aufheben',
        'cancel_deletion_description' => 'Eine Inhaberin oder ein Inhaber hat den Arbeitsbereich gelöscht. Er ist gesperrt und wird nach sieben Tagen endgültig gelöscht. Hebst du die Löschung auf, ist er sofort wieder zugänglich.',
        'deletion_cancelled' => 'Die Löschung ist aufgehoben.',
        'fields' => [
            'name' => 'Name',
            'slug' => 'Adresse',
            'slug_help' => 'Teil der URL (/w/…). Bleibt beim Umbenennen gleich, damit Links gültig bleiben.',
            'first_owner' => 'Erste*r Inhaber*in',
            'first_owner_help' => 'Diese Person wird Inhaber*in und kann weitere Mitglieder einladen.',
            'members_count' => 'Mitglieder',
            'created_at' => 'Erstellt am',
            'deletion_requested_at' => 'Gelöscht am',
        ],
        'members' => [
            'title' => 'Mitglieder',
            'role' => 'Rolle',
            'joined_at' => 'Beigetreten am',
            'add' => 'Mitglied hinzufügen',
            'change_role' => 'Rolle ändern',
            'remove' => 'Entfernen',
        ],
    ],

    'activities' => [
        'singular' => 'Protokolleintrag',
        'plural' => 'Audit-Protokoll',
        'system' => 'System',
        'fields' => [
            'created_at' => 'Zeitpunkt',
            'event' => 'Ereignis',
            'subject' => 'Objekt',
            'causer' => 'Ausgelöst von',
            'properties' => 'Details',
        ],
    ],
];
