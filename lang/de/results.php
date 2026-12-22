<?php

return [

    'linked' => 'Das Resultat ist verknüpft. Die Szenarien sind jetzt eingefroren.',
    'unlinked' => 'Die Verknüpfung wurde entfernt. Die Szenarien lassen sich wieder bearbeiten.',
    'frozen' => 'Mit dem Resultat ist diese Abstimmung abgeschlossen. Ihre Szenarien lassen sich nicht mehr ändern.',
    'vote_fixed' => 'Das lässt sich nicht ändern, solange ein Resultat verknüpft ist.',

    'added' => 'Das Resultat wurde hinzugefügt.',
    'saved' => 'Das Resultat wurde gespeichert.',
    'deleted' => 'Das Resultat wurde gelöscht.',
    'in_use' => 'Mit diesem Resultat wird eine Abstimmung verglichen. Entfernen Sie dort zuerst die Verknüpfung.',
    'untitled' => 'Abstimmung Nr. :number',

    // Looking up a vote by what people copy from the Amtliches Bulletin.
    'reference' => [
        'empty' => 'Fügen Sie den Verweis aus dem Amtlichen Bulletin ein, zum Beispiel «25.059/31147».',
        'unreadable' => 'Darin ist keine Abstimmungsnummer zu erkennen. Sie steht im Amtlichen Bulletin beim Wort «namentlich» und sieht so aus: «25.059/31147».',
        'number_missing' => '«:affair» ist nur die Nummer des Geschäfts. Es fehlt die Nummer der Abstimmung nach dem Schrägstrich, zum Beispiel «:affair/31147».',
        'several' => 'Der Text enthält mehrere Abstimmungen: :found. Fügen Sie nur eine davon ein.',
        'wrong_link' => 'Dieser Link führt nicht zu einem Abstimmungsprotokoll. Kopieren Sie im Amtlichen Bulletin den Link, der mit «namentlich» beginnt.',
        'other_affair' => '«:reference» gehört zum Geschäft :other, nicht zu :affair. Fügen Sie das Resultat dort hinzu.',
        'unknown_affair' => '«:reference» gehört zum Geschäft :other, nicht zu :affair. Erfassen Sie zuerst das Geschäft :other und fügen Sie das Resultat dort hinzu.',
        'affair_needed' => 'Bei «:reference» fehlt die Nummer des Geschäfts. Geben Sie sie ein, zum Beispiel «25.059».',
        'unknown_number' => 'Kein Geschäft mit der Nummer :affair gefunden.',
        'not_found' => 'Im Geschäft :affair gibt es keine Abstimmung mit der Nummer :number. Prüfen Sie die Nummer. Resultate des Ständerates erscheinen meist erst am Morgen nach der Abstimmung.',
    ],

    // «Resultat importieren» without an affair in the workspace (D-095).
    'import' => [
        'done' => 'Das Resultat wurde importiert.',
        'done_with_affair' => 'Das Geschäft :number und das Resultat wurden importiert.',
        'already_added' => 'Dieses Resultat ist im Geschäft :number bereits erfasst.',
        'manual_affair' => 'Das Geschäft :number ist in diesem Arbeitsbereich von Hand erfasst. Resultate gibt es nur für Geschäfte aus Curia Vista.',
    ],

    'errors' => [
        'unavailable' => 'Die Resultate sind im Moment nicht erreichbar. Versuchen Sie es später noch einmal.',
        'not_found' => 'Dieses Resultat gehört nicht zu diesem Geschäft und diesem Rat.',
        'no_votings' => 'Zu dieser Abstimmung sind noch keine einzelnen Stimmen veröffentlicht. Versuchen Sie es später noch einmal.',
        'unknown_people' => 'Das Resultat enthält Personen, die Votometer nicht kennt (Nummer :numbers). Es wurde nichts übernommen. Melden Sie das den Administrator*innen: Meist hilft ein Abgleich der Ratsmitglieder.',
        'unknown_code' => 'Das Resultat enthält Angaben, die Votometer nicht kennt. Es wurde nichts übernommen. Melden Sie das den Administrator*innen.',
    ],

];
