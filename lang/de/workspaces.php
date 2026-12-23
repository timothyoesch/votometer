<?php

return [

    'roles' => [
        'owner' => 'Inhaber*in',
        'editor' => 'Bearbeiter*in',
        'viewer' => 'Leser*in',
    ],

    'created' => 'Der Arbeitsbereich wurde erstellt.',
    'saved' => 'Die Änderungen wurden gespeichert.',

    'members' => [
        'role_changed' => 'Die Rolle wurde geändert.',
        'removed' => 'Das Mitglied wurde entfernt.',
        'left' => 'Du hast den Arbeitsbereich verlassen.',
        'last_owner' => 'Ein Arbeitsbereich braucht mindestens eine*n Inhaber*in. Bestimme zuerst eine weitere Person als Inhaber*in.',
        'last_owner_delete_account' => 'Du bist die*der einzige Inhaber*in von «:workspace». Bestimme zuerst eine weitere Person als Inhaber*in.',
        'owner_needs_verified_email' => 'Inhaber*innen brauchen eine bestätigte E-Mail-Adresse. Diese Person muss ihre Adresse zuerst bestätigen.',
    ],

    'invitations' => [
        'sent' => 'Die Einladung wurde versendet.',
        'revoked' => 'Die Einladung wurde zurückgezogen.',
        'accepted' => 'Willkommen! Du bist jetzt Mitglied des Arbeitsbereichs.',
        'already_member' => 'Diese Person ist bereits Mitglied des Arbeitsbereichs.',
        'invalid' => 'Diese Einladung ist ungültig, abgelaufen oder wurde bereits verwendet.',
        'wrong_account' => 'Diese Einladung gilt für eine andere E-Mail-Adresse.',
        'verify_first' => 'Bitte bestätige zuerst deine E-Mail-Adresse. Danach kannst du diese Einladung annehmen, oder du verwendest den Link aus der Einladungs-E-Mail.',
        'no_link_for_owners' => 'Für Einladungen als Inhaber*in gibt es keinen kopierbaren Link, weil Inhaber*innen eine bestätigte E-Mail-Adresse brauchen.',

        'mail' => [
            'subject' => 'Einladung zu Votometer',
            'intro' => ':name hat dich eingeladen, in einem Arbeitsbereich auf Votometer mitzuarbeiten.',
            'action' => 'Einladung ansehen',
            'expiry' => 'Der Link ist bis am :date gültig.',
            'ignore' => 'Falls du diese Einladung nicht erwartet hast, kannst du diese E-Mail ignorieren.',
        ],
    ],

    // D-111
    'deletion' => [
        'requested' => 'Der Arbeitsbereich ist gesperrt und wird in :days Tagen endgültig gelöscht.',
        'wrong_name' => 'Gib den Namen des Arbeitsbereichs genau so ein, wie er oben steht.',
        'wrong_code' => 'Der Code stimmt nicht. Nimm den aktuellen Code aus deiner Authenticator-App oder einen Wiederherstellungscode.',
        'two_factor_needed' => 'Richte zuerst die Zwei-Faktor-Anmeldung ein.',
        'mail' => [
            'subject' => 'Votometer: Ein Arbeitsbereich wird gelöscht',
            'intro' => ':name hat den Arbeitsbereich «:workspace» gelöscht. Er ist ab sofort gesperrt und wird in :days Tagen endgültig gelöscht.',
            'undo' => 'War das nicht abgesprochen? Melde dich bei der Administration von Votometer; bis dahin lässt sich die Löschung rückgängig machen.',
        ],
    ],
];
