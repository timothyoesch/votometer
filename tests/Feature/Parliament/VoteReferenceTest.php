<?php

use App\Enums\Council;
use App\Parliament\Import\VoteReference;
use App\Parliament\Import\VoteReferenceException;

/*
 * What people copy from the Amtliches Bulletin (D-083). The link there reads
 * "namentlich - nominatif: 25.059/31147" in German, French and Italian.
 */

const NR_RECORD = 'https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_31147.pdf';
const SR_RECORD = 'https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8620.pdf';

it('reads affair and number', function (string $pasted, ?string $affair = '25.059', string $number = '31147', ?Council $council = null) {
    $reference = VoteReference::parse($pasted);

    expect([$reference->shortNumber, $reference->number, $reference->council])->toBe([$affair, $number, $council]);
})->with([
    'text of the link' => ['namentlich - nominatif: 25.059/31147'],
    'with the brackets around it' => ['(namentlich - nominatif: 25.059/31147)'],
    'end of a sentence' => ['Siehe 25.059/31147.'],
    'only the reference' => ['25.059/31147'],
    'spaces and line breaks around it' => ["\n  25.059/31147 \t\r\n"],
    'spaces around the slash' => ['25.059 / 31147'],
    'line break at the slash' => ["25.059/\n31147"],
    'non-breaking spaces' => ["nominatif:\u{00A0}25.059\u{202F}/\u{00A0}31147"],
    'invisible characters' => ["\u{FEFF}25.059\u{200B}/\u{00AD}31\u{200D}147\u{200E}"],
    'full-width characters' => ['２５．０５９／３１１４７'],
    'other slashes' => ["25.059\u{2044}31147"],
    'a whole passage' => ["Abstimmung - Vote\n(namentlich - nominatif: 25.059/31147)\nFür den Antrag der Minderheit ... 127 Stimmen\nFür den Antrag der Mehrheit ... 59 Stimmen\n(5 Enthaltungen)\n17.09.2025 AB 2025 N 1460"],
    'the same reference twice' => ['25.059/31147 25.059/31147'],
    'three digits after the dot or four' => ['21.2004/12', '21.2004', '12'],
    'Council of States' => ['namentlich - nominatif: 25.059/8620', '25.059', '8620'],
    'only the number' => ['31147', null],
    'only the number, with zeros' => [' 0031147 ', null],
    'address, National Council' => [NR_RECORD, null, '31147', Council::NR],
    'address, Council of States' => [SR_RECORD, null, '8620', Council::SR],
    'address without https' => ['parlament.ch/poly/Abstimmung/52/out/vote_52_31147.pdf', null, '31147', Council::NR],
    'address with a page' => [NR_RECORD.'#page=2', null, '31147', Council::NR],
    'address at the end of a sentence' => ['Siehe '.NR_RECORD.'.', null, '31147', Council::NR],
    'name of the PDF, National Council' => ['vote_52_31147.pdf', null, '31147', Council::NR],
    'name of the PDF, Council of States' => ['Abstimmung_52_8620.pdf', null, '8620', Council::SR],
    'text and address' => ['[namentlich - nominatif: 25.059/31147]('.NR_RECORD.')', '25.059', '31147', Council::NR],
    'HTML of the link' => ['<a href="'.SR_RECORD.'" title="Abstimmung_52_8620.pdf">namentlich - nominatif: 25.059/8620</a>', '25.059', '8620', Council::SR],
]);

it('says what is wrong', function (string $pasted, string $message) {
    expect(fn () => VoteReference::parse($pasted))->toThrow(VoteReferenceException::class, $message);
})->with([
    'nothing' => ['', 'Fügen Sie den Verweis aus dem Amtlichen Bulletin ein, zum Beispiel «25.059/31147».'],
    'only invisible characters' => [" \u{200B}\u{00A0}", 'Fügen Sie den Verweis aus dem Amtlichen Bulletin ein'],
    'words' => ['Gesamtabstimmung', 'Darin ist keine Abstimmungsnummer zu erkennen. Sie steht im Amtlichen Bulletin beim Wort «namentlich» und sieht so aus: «25.059/31147».'],
    'a passage without the link' => ['Für den Antrag der Minderheit ... 127 Stimmen', 'Darin ist keine Abstimmungsnummer zu erkennen'],
    'a date' => ['17.09.2025', 'Darin ist keine Abstimmungsnummer zu erkennen'],
    'a number that is too long' => ['25.059/31147311', 'Darin ist keine Abstimmungsnummer zu erkennen'],
    'zero' => ['0', 'Darin ist keine Abstimmungsnummer zu erkennen'],
    'the affair without its dot' => ['25059/31147', 'Darin ist keine Abstimmungsnummer zu erkennen'],
    'only the affair' => ['25.059', '«25.059» ist nur die Nummer des Geschäfts. Es fehlt die Nummer der Abstimmung nach dem Schrägstrich, zum Beispiel «25.059/31147».'],
    'copied up to the slash' => ['namentlich - nominatif: 25.059/', 'Es fehlt die Nummer der Abstimmung'],
    'the next affair is no number' => ['25.059/ 25.058/', '«25.059» ist nur die Nummer des Geschäfts.'],
    'two votes' => ['25.059/31147 und 25.059/31148', 'Der Text enthält mehrere Abstimmungen: 25.059/31147, 25.059/31148. Fügen Sie nur eine davon ein.'],
    'two affairs' => ['25.059/31147, 25.058/31147', 'Der Text enthält mehrere Abstimmungen: 25.059/31147, 25.058/31147.'],
    'text and address of different votes' => ['25.059/31148 '.NR_RECORD, 'Der Text enthält mehrere Abstimmungen: 25.059/31148, 31147.'],
    'page of the affair' => ['https://www.parlament.ch/de/ratsbetrieb/suche-curia-vista/geschaeft?AffairId=20250059', 'Dieser Link führt nicht zu einem Abstimmungsprotokoll. Kopieren Sie im Amtlichen Bulletin den Link, der mit «namentlich» beginnt.'],
    'page of the Bulletin' => ['https://www.parlament.ch/de/ratsbetrieb/amtliches-bulletin/amtliches-bulletin-die-verhandlungen?SubjectId=69108#votum21', 'Dieser Link führt nicht zu einem Abstimmungsprotokoll'],
    'another site with the same path' => ['https://parlament.ch.example.com/poly/Abstimmung/52/out/vote_52_31147.pdf', 'Dieser Link führt nicht zu einem Abstimmungsprotokoll'],
]);

it('does not fail on broken text', function () {
    expect(fn () => VoteReference::parse("25.059/\xB1\x31"))->toThrow(VoteReferenceException::class)
        ->and(fn () => VoteReference::parse(str_repeat('25.059/ ', 5000)))->toThrow(VoteReferenceException::class);
});
