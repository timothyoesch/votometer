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
        ],
        'filters' => [
            'deactivated' => 'Deaktiviert',
        ],
        'actions' => [
            'deactivate' => 'Deaktivieren',
            'deactivate_description' => 'Die Person wird sofort abgemeldet und kann sich nicht mehr anmelden. Ihre Mitgliedschaften und Einträge bleiben erhalten.',
            'reactivate' => 'Reaktivieren',
            'send_password_reset' => 'Link zum Zurücksetzen des Passworts senden',
        ],
        'notifications' => [
            'deactivated' => 'Benutzer*in deaktiviert.',
            'reactivated' => 'Benutzer*in reaktiviert.',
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
        'delete_description' => 'Der Arbeitsbereich wird mit allen Mitgliedschaften und Einladungen endgültig gelöscht.',
        'fields' => [
            'name' => 'Name',
            'slug' => 'Adresse',
            'slug_help' => 'Teil der URL (/w/…). Bleibt beim Umbenennen gleich, damit Links gültig bleiben.',
            'first_owner' => 'Erste*r Inhaber*in',
            'first_owner_help' => 'Diese Person wird Inhaber*in und kann weitere Mitglieder einladen.',
            'members_count' => 'Mitglieder',
            'created_at' => 'Erstellt am',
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
