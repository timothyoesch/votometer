<x-print.layout
    :title="$document->title"
    :for-pdf="true"
    :footer="trim(($affair->short_number ?? '').' '.$affair->title).' · '.__('print.version', ['version' => $document->version, 'date' => $document->updated_at?->format('d.m.Y')])"
>
    <p class="muted">{{ trim(($affair->short_number ?? '').' '.$affair->title) }}</p>
    <h1>{{ $document->title }}</h1>
    {{-- Rendered on the server from checked JSON (D-055, D-098). --}}
    <div class="prose">{!! $document->body_html !!}</div>
</x-print.layout>
