<?php

use App\Enums\OfficialDecision;
use App\Enums\Stance;
use App\Tally\ResultComparison;

it('compares every stance with every decision (docs/tally.md)', function (Stance $stance, array $expected) {
    $actual = [];
    foreach (OfficialDecision::cases() as $decision) {
        $actual[$decision->value] = ResultComparison::match($stance, $decision);
    }

    expect($actual)->toEqual([...$expected, 'president' => 'not_rated', 'resigned' => 'not_rated']);
})->with([
    'Ja' => [Stance::Yes, ['yes' => 'hit', 'no' => 'surprise', 'abstain' => 'deviation', 'present' => 'deviation', 'absent' => 'deviation', 'excused' => 'deviation']],
    'eher Ja' => [Stance::LeanYes, ['yes' => 'hit', 'no' => 'surprise', 'abstain' => 'deviation', 'present' => 'deviation', 'absent' => 'deviation', 'excused' => 'deviation']],
    'Enthaltung' => [Stance::Abstain, ['yes' => 'deviation', 'no' => 'deviation', 'abstain' => 'hit', 'present' => 'deviation', 'absent' => 'deviation', 'excused' => 'deviation']],
    'eher Nein' => [Stance::LeanNo, ['yes' => 'surprise', 'no' => 'hit', 'abstain' => 'deviation', 'present' => 'deviation', 'absent' => 'deviation', 'excused' => 'deviation']],
    'Nein' => [Stance::No, ['yes' => 'surprise', 'no' => 'hit', 'abstain' => 'deviation', 'present' => 'deviation', 'absent' => 'deviation', 'excused' => 'deviation']],
    'Abwesend' => [Stance::Absent, ['yes' => 'deviation', 'no' => 'deviation', 'abstain' => 'deviation', 'present' => 'hit', 'absent' => 'hit', 'excused' => 'hit']],
    'Offen' => [Stance::Unknown, ['yes' => 'open', 'no' => 'open', 'abstain' => 'open', 'present' => 'open', 'absent' => 'open', 'excused' => 'open']],
]);

it('rates only members with an expectation', function () {
    expect(ResultComparison::summary(['hit', 'hit', 'surprise', 'deviation', 'open', 'open', 'not_rated']))->toBe([
        'hits' => 2, 'surprises' => 1, 'deviations' => 1, 'open' => 2, 'notRated' => 1, 'rated' => 4, 'accuracy' => 50,
    ])
        ->and(ResultComparison::summary(['open', 'not_rated'])['accuracy'])->toBeNull()
        ->and(ResultComparison::summary([])['accuracy'])->toBeNull();
});

it('reads the codes of OpenParlData', function () {
    expect(array_map(OfficialDecision::fromOpenParlData(...), ['yes', 'no', 'abstention', 'absent', 'absent_excused', 'abstention_president']))
        ->toBe([OfficialDecision::Yes, OfficialDecision::No, OfficialDecision::Abstain, OfficialDecision::Absent, OfficialDecision::Excused, OfficialDecision::President])
        ->and(fn () => OfficialDecision::fromOpenParlData('maybe'))->toThrow(UnexpectedValueException::class);
});
