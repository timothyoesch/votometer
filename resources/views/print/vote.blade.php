@php
    $outcome = fn (array $o) => __('print.results.'.$o['result']).($o['by_president'] ? __('print.by_president') : '');
    $confidential = $committee ? __('print.confidential', ['circles' => $circles === [] ? '–' : implode(', ', $circles)]) : null;
@endphp
<x-print.layout
    :title="$vote->council->value.' – '.$vote->title"
    :for-pdf="$forPdf"
    :pdf-url="$pdfUrl"
    :confidential="$confidential"
    :footer="__('print.printed', ['date' => $printedAt, 'name' => $printedBy])"
>
    @unless ($forPdf)
        <x-slot:toolbar>
            @if ($scenarios->count() > 1)
                <form method="get">
                    <label>{{ __('print.scenario') }}
                        <select name="scenario">
                            @foreach ($scenarios as $s)
                                <option value="{{ $s->id }}" @selected($s->id === $scenario->id)>{{ $s->name }}{{ $s->is_main ? ' ★' : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit">{{ __('print.show') }}</button>
                </form>
            @endif
        </x-slot:toolbar>
    @endunless

    <p class="muted">{{ trim(($affair->short_number ?? '').' '.$affair->title) }}</p>
    <h1>{{ $vote->council->value }} – {{ $vote->title }}</h1>
    <div class="meta">
        @if ($committee)
            <span><b>{{ __('print.committee') }}:</b> {{ $committee->abbreviation ?? $committee->name_de }}</span>
        @endif
        @if ($vote->planned_date)
            <span><b>{{ __('print.planned') }}:</b> {{ $vote->planned_date->format('d.m.Y') }}</span>
        @endif
        <span><b>{{ __('print.roster') }}:</b> {{ $vote->roster_date->format('d.m.Y') }}</span>
        <span><b>{{ __('print.position') }}:</b> {{ $vote->our_position->value === 'yes' ? __('print.yes') : __('print.no') }}</span>
        <span><b>{{ __('print.rule') }}:</b> {{ $vote->majority_rule->label() }}</span>
        <span><b>{{ __('print.scenario') }}:</b> {{ $scenario->name }}</span>
    </div>

    <section class="headline" data-test="print-headline">
        <div class="big">{{ $tally['headline']['yes'] }} {{ __('print.yes') }} : {{ $tally['headline']['no'] }} {{ __('print.no') }} → {{ $outcome($tally['expected']) }}</div>
        <div class="muted">{{ __('print.expected') }} · {{ __('print.rest', ['abstain' => $tally['headline']['abstain'], 'open' => $tally['headline']['open'], 'absent' => $tally['headline']['absent']]) }}</div>
        <dl>
            <div><dt>{{ __('print.firm') }}</dt><dd>{{ $tally['firm']['yes'] }} : {{ $tally['firm']['no'] }} · {{ $outcome($tally['firm']) }}</dd></div>
            <div><dt>{{ __('print.best') }}</dt><dd>{{ $tally['best']['yes'] }} : {{ $tally['best']['no'] }} · {{ $outcome($tally['best']) }}</dd></div>
            <div><dt>{{ __('print.worst') }}</dt><dd>{{ $tally['worst']['yes'] }} : {{ $tally['worst']['no'] }} · {{ $outcome($tally['worst']) }}</dd></div>
        </dl>
    </section>

    <h2>{{ __('print.members') }}</h2>
    <p class="muted">{{ __('print.highlight') }}</p>
    @foreach ($groups as $group)
        <div class="group">
            <h3>{{ $group['name'] }} <span class="muted">({{ count($group['members']) }})</span></h3>
            <table>
                <thead>
                <tr>
                    <th style="width: 34%">{{ __('print.columns.name') }}</th>
                    <th style="width: 8%">{{ __('print.columns.canton') }}</th>
                    <th style="width: 16%">{{ __('print.columns.stance') }}</th>
                    <th style="width: 26%">{{ __('print.columns.owners') }}</th>
                    <th style="width: 16%">{{ __('print.columns.contact') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($group['members'] as $member)
                    <tr @class(['highlight' => $member['highlight']]) data-test="print-member">
                        <td>
                            {{ $member['name'] }}@if ($member['party']) <span class="muted">({{ $member['party'] }})</span>@endif
                            @if ($member['presiding']) <span class="muted">· {{ __('print.presiding') }}</span>@endif
                            @if ($member['standsInFor']) <span class="muted">· {{ __('print.stands_in_for', ['name' => $member['standsInFor']]) }}</span>@endif
                        </td>
                        <td>{{ $member['canton'] }}</td>
                        <td class="stance stance-{{ $member['stance'] }}">{{ $member['stanceLabel'] }}</td>
                        <td>{{ implode(', ', $member['owners']) }}</td>
                        <td>{{ $member['lastContact'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</x-print.layout>
