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
        'left' => 'Sie haben den Arbeitsbereich verlassen.',
        'last_owner' => 'Ein Arbeitsbereich braucht mindestens eine*n Inhaber*in. Bestimmen Sie zuerst eine weitere Person als Inhaber*in.',
        'last_owner_delete_account' => 'Sie sind die*der einzige Inhaber*in von «:workspace». Bestimmen Sie zuerst eine weitere Person als Inhaber*in.',
        'owner_needs_verified_email' => 'Inhaber*innen brauchen eine bestätigte E-Mail-Adresse. Diese Person muss ihre Adresse zuerst bestätigen.',
    ],

    'invitations' => [
        'sent' => 'Die Einladung wurde versendet.',
        'revoked' => 'Die Einladung wurde zurückgezogen.',
        'accepted' => 'Willkommen! Sie sind jetzt Mitglied des Arbeitsbereichs.',
        'already_member' => 'Diese Person ist bereits Mitglied des Arbeitsbereichs.',
        'invalid' => 'Diese Einladung ist ungültig, abgelaufen oder wurde bereits verwendet.',
        'wrong_account' => 'Diese Einladung gilt für eine andere E-Mail-Adresse.',
        'verify_first' => 'Bitte bestätigen Sie zuerst Ihre E-Mail-Adresse. Danach können Sie diese Einladung annehmen, oder Sie verwenden den Link aus der Einladungs-E-Mail.',
        'no_link_for_owners' => 'Für Einladungen als Inhaber*in gibt es keinen kopierbaren Link, weil Inhaber*innen eine bestätigte E-Mail-Adresse brauchen.',

        'mail' => [
            'subject' => 'Einladung zu Votometer',
            'intro' => ':name hat Sie eingeladen, in einem Arbeitsbereich auf Votometer mitzuarbeiten.',
            'action' => 'Einladung ansehen',
            'expiry' => 'Der Link ist bis am :date gültig.',
            'ignore' => 'Falls Sie diese Einladung nicht erwartet haben, können Sie diese E-Mail ignorieren.',
        ],
    ],

];
