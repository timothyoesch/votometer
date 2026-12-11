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
    ],

    'invitations' => [
        'sent' => 'Die Einladung wurde versendet.',
        'revoked' => 'Die Einladung wurde zurückgezogen.',
        'accepted' => 'Willkommen! Sie sind jetzt Mitglied des Arbeitsbereichs.',
        'already_member' => 'Diese Person ist bereits Mitglied des Arbeitsbereichs.',
        'invalid' => 'Diese Einladung ist ungültig, abgelaufen oder wurde bereits verwendet.',
        'wrong_account' => 'Diese Einladung gilt für eine andere E-Mail-Adresse.',

        'mail' => [
            'subject' => 'Einladung zu Votometer',
            'intro' => ':name hat Sie eingeladen, in einem Arbeitsbereich auf Votometer mitzuarbeiten.',
            'action' => 'Einladung ansehen',
            'expiry' => 'Der Link ist bis am :date gültig.',
            'ignore' => 'Falls Sie diese Einladung nicht erwartet haben, können Sie diese E-Mail ignorieren.',
        ],
    ],

];
