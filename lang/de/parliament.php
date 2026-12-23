<?php

return [

    'councils' => [
        'NR' => 'Nationalrat',
        'SR' => 'Ständerat',
    ],

    'navigation_group' => 'Parlamentsdaten',

    'credit' => '© ParlCH',

    'people' => [
        'singular' => 'Ratsmitglied',
        'plural' => 'Ratsmitglieder',
        'fields' => [
            'portrait' => 'Porträt',
            'name' => 'Name',
            'person_number' => 'Personennummer',
            'council' => 'Rat',
            'canton' => 'Kanton',
            'parl_group' => 'Fraktion',
            'party' => 'Partei',
            'seat' => 'Sitz',
            'gender' => 'Geschlecht',
            'birth_date' => 'Geburtsdatum',
            'language' => 'Sprache',
            'synced_at' => 'Zuletzt synchronisiert',
        ],
        'filters' => [
            'active_today' => 'Heute im Amt',
        ],
        'genders' => [
            'f' => 'weiblich',
            'm' => 'männlich',
        ],
        'languages' => [
            'de' => 'Deutsch',
            'fr' => 'Französisch',
            'it' => 'Italienisch',
            'rm' => 'Rätoromanisch',
        ],
        'language_sources' => [
            'odata' => 'Parlamentsdaten',
            'openparldata' => 'OpenParlData',
            'canton' => 'abgeleitet vom Kanton',
            'admin' => 'von Hand gesetzt',
        ],
        'set_language' => 'Sprache festlegen',
        'language_automatic' => 'Automatisch (aus den Daten)',
        'language_help' => 'Eine von Hand gesetzte Sprache wird von der Synchronisierung nicht überschrieben.',
        'language_saved' => 'Die Sprache wurde gespeichert.',
        'portrait_credit' => 'Porträt: :credit',
        'no_portrait' => 'Kein Porträt',
    ],

    'memberships' => [
        'council' => 'Ratsmandate',
        'parl_group' => 'Fraktionen',
        'party' => 'Parteien',
        'committee' => 'Kommissionen',
        'fields' => [
            'start_date' => 'Von',
            'end_date' => 'Bis',
            'function' => 'Funktion',
            'committee' => 'Kommission',
        ],
    ],

    'parl_groups' => [
        'singular' => 'Fraktion',
        'plural' => 'Fraktionen',
        'fields' => [
            'abbreviation' => 'Kürzel',
            'name' => 'Name',
            'name_fr' => 'Name (französisch)',
            'color' => 'Farbe',
            'color_hex' => 'Farbe aus den Parlamentsdaten',
            'color_override' => 'Eigene Farbe',
            'color_override_help' => 'Leer lassen, um die Farbe aus den Parlamentsdaten zu verwenden.',
            'active' => 'Aktiv',
            'members_today' => 'Mitglieder heute',
        ],
    ],

    // Seat history (D-097).
    'seats' => [
        'title' => 'Sitze',
        'description' => 'Curia Vista kennt nur die heutige Sitzordnung. Votometer hält jede Änderung an dem Tag fest, an dem die nächtliche Synchronisation sie sieht.',
        'backfilled' => 'Ab Mandatsbeginn angenommen',
        'backfilled_help' => 'Die Sitzgeschichte beginnt mit Votometer 1.0. Für frühere Tage wird der damalige Sitz ab Beginn des Mandats angenommen.',
    ],

    // «Sessionen» (D-096).
    'sessions' => [
        'singular' => 'Session',
        'plural' => 'Sessionen',
        'description' => 'An Sessionstagen werden die verfolgten Geschäfte und neue Resultate zwischen 8 und 20 Uhr alle zwei Stunden aktualisiert. Curia Vista nennt eine Session erst, wenn sie begonnen hat: Trag kommende Sessionen und kurzfristig einberufene Sondersessionen hier selbst ein.',
        'name_placeholder' => 'z. B. Sondersession 2027',
        'fields' => [
            'name' => 'Name',
            'start_date' => 'Erster Tag',
            'end_date' => 'Letzter Tag',
            'source' => 'Quelle',
        ],
        'sources' => [
            'odata' => 'Curia Vista',
            'manual' => 'Von Hand',
        ],
    ],

    'topics' => [
        'singular' => 'Thema',
        'plural' => 'Themen',
        'fields' => [
            'parl_tag_id' => 'ID',
            'name_de' => 'Deutsch',
            'name_fr' => 'Französisch',
            'affairs_count' => 'Geschäfte',
        ],
    ],

    'sync' => [
        'singular' => 'Synchronisierung',
        'plural' => 'Synchronisierungen',
        'types' => [
            'members' => 'Ratsmitglieder',
            'topics' => 'Themen und Geschäftstypen',
            'portraits' => 'Porträts',
            'affairs' => 'Verfolgte Geschäfte',
        ],
        'statuses' => [
            'running' => 'Läuft',
            'succeeded' => 'Erfolgreich',
            'failed' => 'Fehlgeschlagen',
        ],
        'fields' => [
            'type' => 'Art',
            'status' => 'Status',
            'started_at' => 'Gestartet',
            'finished_at' => 'Beendet',
            'duration' => 'Dauer',
            'triggered_by' => 'Ausgelöst von',
            'scheduled' => 'Zeitplan',
            'error' => 'Fehler',
            'stats' => 'Statistik',
        ],
        'actions' => [
            'start' => 'Synchronisieren',
            'start_members' => 'Ratsmitglieder synchronisieren',
            'start_topics' => 'Themen synchronisieren',
            'start_portraits' => 'Porträts synchronisieren',
            'start_affairs' => 'Verfolgte Geschäfte aktualisieren',
            'queued' => 'Die Synchronisierung wurde gestartet. Das Ergebnis erscheint in dieser Liste.',
            'already_running' => 'Diese Synchronisierung läuft bereits.',
        ],
        'slow' => [
            'subject' => 'Synchronisierung dauert lange: :type',
            'running' => 'Die Synchronisierung «:type» läuft seit :minutes Minuten (gestartet am :started).',
            'finished' => 'Die Synchronisierung «:type» hat :minutes Minuten gedauert (gestartet am :started).',
            'hint' => 'Meist antwortet die Datenquelle langsam. Nach :timeout Minuten wird die Synchronisierung abgebrochen; steht sie danach noch auf «Läuft», ist der Worker ausgefallen. Prüfe Horizon und das Protokoll.',
            'action' => 'Synchronisierung ansehen',
        ],
        'command' => [
            'unknown' => 'Unbekannte Auswahl «:what». Erlaubt sind members, topics, portraits, affairs oder all.',
            'queued' => 'Die Synchronisierung wurde in die Warteschlange gestellt.',
        ],
    ],

    'roster' => [
        'heading' => 'Zusammensetzung der Räte',
        'description' => 'Stand heute, aus der letzten Synchronisierung.',
        'members' => ':active von :size Sitzen besetzt',
        'president' => 'Präsidium: :name',
        'vacancies' => 'Vakanzen',
        'no_vacancies' => 'Keine Vakanzen',
        'upcoming' => 'Angekündigte Wechsel',
        'leaves' => ':person (:canton) scheidet am :date aus',
        'joins' => ':person (:canton) tritt am :date ein',
        'never_synced' => 'Noch nicht synchronisiert.',
        'last_sync' => 'Ratsmitglieder, zuletzt am :date',
    ],

    'health' => [
        'errors' => 'Fehler',
        'warnings' => 'Hinweise',
        'vacancy' => ':canton: Sitz von :person (ausgeschieden am :left_on) ist vakant',
        'several_mandates' => ':council: :person hat mehrere gültige Mandate.',
        'no_canton' => ':council: :person hat keinen Kanton.',
        'no_parl_group' => ':council: :person gehört keiner Fraktion an.',
        'several_parl_groups' => ':council: :person gehört mehreren Fraktionen an.',
        'no_party' => ':council: :person gehört keiner Partei an.',
        'several_parties' => ':council: :person gehört mehreren Parteien an.',
        'no_seat' => ':council: :person hat keine Sitznummer.',
        'seat_used_twice' => ':council: Sitz :seat ist doppelt vergeben.',
        'too_many_for_canton' => 'Ständerat: :canton hat :count statt höchstens :limit Mitglieder.',
        'too_many_members' => ':council: :count Mitglieder bei :size Sitzen.',
        'in_both_councils' => ':person ist in beiden Räten.',
        'no_president' => ':council: Kein Präsidium gefunden.',
        'vacancies_unexplained' => ':council: :open freie Sitze, aber nur :explained erklärbare Vakanzen.',
    ],

    // «Verlauf (offizielle Daten)» on the affair page (D-094).
    'changes' => [
        'kinds' => [
            'status' => 'Status',
            'title' => 'Titel',
            'texts' => 'Texte',
            'bills' => 'Vorlagen',
            'resolution' => 'Beschluss',
            'result' => 'Resultat',
        ],
        'summaries' => [
            'status' => 'Status geändert: «:old» → «:new»',
            'title' => 'Titel geändert: «:old» → «:new»',
            'texts' => 'Texte geändert: :fields',
            'resolution' => ':body:bill: :text',
            'result' => 'Neues Resultat im :council: :subject (:yes Ja, :no Nein)',
        ],
        'texts' => [
            'submitted_text' => 'Eingereichter Text',
            'reason_text' => 'Begründung',
            'federal_council_response_text' => 'Stellungnahme des Bundesrates',
            'federal_council_proposal_text' => 'Antrag des Bundesrates',
            'initial_situation' => 'Ausgangslage',
        ],
        'bills' => [
            'added' => 'Neue Vorlage: :bills.',
            'removed' => 'Vorlage entfernt: :bills.',
            'renamed' => 'Vorlage umbenannt: :bills.',
        ],
    ],

];
