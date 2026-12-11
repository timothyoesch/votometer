<?php

it('replaces ß in package translations', function () {
    // Filament's German translation says "Schließen".
    expect(__('filament-actions::view.single.modal.actions.close.label', [], 'de'))->toBe('Schliessen');
});

it('replaces ß in whole translation groups', function () {
    $strings = collect(trans('filament-panels::global-search', [], 'de'))->flatten()->implode(' ');

    expect($strings)->toContain('schliessen')->not->toContain('ß');
});
