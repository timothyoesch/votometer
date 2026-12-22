<?php

use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\Stance;
use App\Tally\TallyCalculator;

/**
 * The same vectors run in Vitest against resources/js/lib/tally.ts.
 */
dataset('tally vectors', function () {
    $vectors = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/tally/vectors.json'), true, flags: JSON_THROW_ON_ERROR);

    foreach ($vectors as $vector) {
        yield $vector['name'] => [$vector['input'], $vector['expect']];
    }
});

/**
 * Asserts that every key in $expected matches $actual (nested, partial).
 */
function expectSubset(array $actual, array $expected, string $path = ''): void
{
    foreach ($expected as $key => $value) {
        expect($actual)->toHaveKey($key);

        if (is_array($value) && is_array($actual[$key]) && ! array_is_list($value)) {
            expectSubset($actual[$key], $value, "{$path}.{$key}");
        } else {
            expect($actual[$key])->toBe($value, "{$path}.{$key}");
        }
    }
}

it('matches the shared vector', function (array $input, array $expected) {
    $result = (new TallyCalculator)->calculate(
        $input['counts'],
        $input['president'] === null ? null : Stance::from($input['president']),
        $input['size'],
        MajorityRule::from($input['rule']),
        OurPosition::from($input['our_position']),
        chairVotes: $input['chair_votes'] ?? false,
    );

    expectSubset($result, $expected);
})->with('tally vectors');

it('counts members, with the president apart under the simple rule', function () {
    $members = [
        ['stance' => Stance::Yes], ['stance' => Stance::Yes], ['stance' => Stance::No],
        ['stance' => Stance::Unknown, 'is_president' => true],
    ];
    $calculator = new TallyCalculator;

    $simple = $calculator->forMembers($members, 4, MajorityRule::Simple, OurPosition::Yes);
    $absolute = $calculator->forMembers($members, 4, MajorityRule::AbsoluteMembers, OurPosition::Yes);

    expect($simple['counts']['unknown'])->toBe(0)
        ->and($simple['president'])->toBe(['stance' => 'unknown'])
        ->and($simple['members'])->toBe(4)
        ->and($absolute['counts']['unknown'])->toBe(1)
        ->and($absolute['president'])->toBeNull()
        ->and($absolute['threshold'])->toBe(3)
        ->and($absolute['expected']['result'])->toBe('rejected');
});

it('uses 5 votes as «knapp» in the NR and 2 in the SR', function () {
    expect(TallyCalculator::narrowLimit(200))->toBe(5)->and(TallyCalculator::narrowLimit(46))->toBe(2);
});

it('counts a voting chair with the members and lets them break a tie (D-106)', function () {
    $members = [
        ['stance' => Stance::Yes], ['stance' => Stance::No], ['stance' => Stance::No],
        ['stance' => Stance::Yes, 'is_president' => true],
    ];

    $tally = (new TallyCalculator)->forMembers($members, 4, MajorityRule::Simple, OurPosition::Yes, chairVotes: true);

    expect($tally['members'])->toBe(4)
        ->and($tally['chair_votes'])->toBeTrue()
        ->and($tally['counts']['yes'])->toBe(2)
        ->and($tally['president'])->toBe(['stance' => 'yes'])
        ->and($tally['expected'])->toMatchArray(['yes' => 2, 'no' => 2, 'result' => 'accepted', 'by_president' => true]);
});
