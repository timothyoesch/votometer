<?php

use App\Parliament\ODataClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(fn () => Sleep::fake());

it('reads the "results" shape and follows __next links', function () {
    $page1 = json_decode(file_get_contents(base_path('tests/Fixtures/parlament/person-page-1-de.json')), true);
    $next = $page1['d']['__next'];
    $page2 = ['d' => ['results' => [['ID' => 99, 'PersonNumber' => 99]]]];

    Http::fake(fn (Request $request) => Http::response(str_contains($request->url(), 'skiptoken') ? $page2 : $page1));

    $rows = app(ODataClient::class)->rowsIn('Person', 'DE')->all();

    expect($rows)->toHaveCount(count($page1['d']['results']) + 1)
        ->and(end($rows)['PersonNumber'])->toBe(99);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'skiptoken') && str_contains($request->url(), '$format=json'));
    expect($next)->toContain('skiptoken');
});

it('reads the bare list shape', function () {
    Http::fake(['*' => Http::response(json_decode(file_get_contents(base_path('tests/Fixtures/parlament/voting-colour-gl-de.json')), true))]);

    $rows = app(ODataClient::class)->rows('Voting', "Language eq 'DE'")->all();

    expect($rows)->toHaveCount(1)->and($rows[0]['ParlGroupCode'])->toBe('GL');
});

it('sends the filter, JSON format and user agent', function () {
    config(['votometer.parliament.user_agent' => 'Votometer Test']);
    Http::fake(['*' => Http::response(['d' => []])]);

    app(ODataClient::class)->rowsIn('Canton', 'FR')->all();

    Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'Votometer Test')
        && str_starts_with($request->url(), 'https://ws.parlament.ch/odata.svc/Canton?')
        && urldecode($request->url()) === "https://ws.parlament.ch/odata.svc/Canton?\$filter=Language eq 'FR'&\$format=json");
});

it('retries server errors', function () {
    Http::fakeSequence()
        ->push('busy', 503)
        ->push(['d' => [['ID' => 1]]]);

    expect(app(ODataClient::class)->rows('Canton', "Language eq 'DE'")->all())->toHaveCount(1);
    Http::assertSentCount(2);
});

it('fails after the retries are used up', function () {
    Http::fake(['*' => Http::response('down', 500)]);

    app(ODataClient::class)->rows('Canton', "Language eq 'DE'")->all();
})->throws(RuntimeException::class, 'Parliament API request failed');

it('does not retry client errors', function () {
    Http::fake(['*' => Http::response('bad request', 400)]);

    expect(fn () => app(ODataClient::class)->rows('Canton', "Language eq 'DE'")->all())->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
});

it('parses OData dates as UTC calendar dates', function (?string $value, ?string $expected) {
    expect(ODataClient::date($value)?->toDateString())->toBe($expected);
})->with([
    'mandate start' => ['/Date(1701648000000)/', '2023-12-04'],
    'with offset' => ['/Date(1734681934160+0060)/', '2024-12-20'],
    'before 1970' => ['/Date(-56678400000)/', '1968-03-16'],
    'null' => [null, null],
    'garbage' => ['tomorrow', null],
]);

it('trims text and turns empty strings into null', function () {
    expect(ODataClient::text("  Christ Katja \n"))->toBe('Christ Katja')
        ->and(ODataClient::text('   '))->toBeNull()
        ->and(ODataClient::text(null))->toBeNull();
});
