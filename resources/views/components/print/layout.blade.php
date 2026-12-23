{{-- Print pages (D-099, D-108): self-contained HTML, also what Gotenberg gets. --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4; margin: 14mm 12mm 18mm; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; font-family: 'Helvetica Neue', Arial, 'Noto Sans', 'Liberation Sans', sans-serif; font-size: 9.5pt; line-height: 1.35; color: #111; background: #fff; }
        .page { max-width: 186mm; margin: 0 auto; padding: 0 0 12mm; }
        h1 { font-size: 15pt; margin: 0 0 1mm; }
        h2 { font-size: 11pt; margin: 6mm 0 2mm; }
        h3 { font-size: 10pt; margin: 4mm 0 1mm; break-after: avoid; }
        .muted { color: #555; }
        .meta { display: flex; flex-wrap: wrap; gap: 1mm 5mm; margin: 2mm 0 0; color: #333; }
        .meta span b { font-weight: 600; }
        .headline { border: 1px solid #ccc; border-radius: 2mm; padding: 3mm 4mm; margin-top: 4mm; break-inside: avoid; }
        .headline .big { font-size: 14pt; font-weight: 700; }
        .headline dl { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1mm 4mm; margin: 2mm 0 0; font-size: 8.5pt; }
        .headline dt { color: #555; }
        .headline dd { margin: 0; }
        table { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        thead { display: table-header-group; }
        th { text-align: left; font-weight: 600; border-bottom: 1px solid #999; padding: 1mm 1.5mm; }
        td { border-bottom: 1px solid #e3e3e3; padding: 1mm 1.5mm; vertical-align: top; }
        tr { break-inside: avoid; }
        tr.highlight td { background: #fff4cc; }
        .stance { font-weight: 600; white-space: nowrap; }
        .stance-yes, .stance-lean_yes { color: #166534; }
        .stance-no, .stance-lean_no { color: #9f1239; }
        .group { break-inside: auto; }
        .prose { font-size: 10.5pt; line-height: 1.5; }
        .prose table td, .prose table th { border: 1px solid #ccc; }
        .prose h2 { font-size: 14pt; margin: 6mm 0 2mm; }
        .prose h3 { font-size: 12pt; margin: 5mm 0 1.5mm; }
        .prose h4 { font-size: 10.5pt; margin: 4mm 0 1mm; break-after: avoid; }
        .prose > :first-child { margin-top: 0; }
        .prose blockquote { border-left: 2px solid #ccc; margin-left: 0; padding-left: 3mm; color: #444; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 7.5pt; color: #444; border-top: 1px solid #ccc; padding-top: 1.5mm; background: #fff; }
        .footer.confidential { color: #9f1239; font-weight: 600; }
        .toolbar { display: flex; flex-wrap: wrap; gap: 3mm; align-items: center; padding: 3mm 0; margin-bottom: 4mm; border-bottom: 1px solid #ddd; font-family: system-ui, sans-serif; font-size: 10pt; }
        .toolbar a, .toolbar button { padding: 1.5mm 3mm; border: 1px solid #bbb; border-radius: 1.5mm; background: #fff; color: #111; text-decoration: none; cursor: pointer; font: inherit; }
        .toolbar .notice { color: #9f1239; }
        @media screen { body { padding: 6mm 4mm; } }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="page">
    @unless ($forPdf ?? false)
        <div class="toolbar">
            {{ $toolbar ?? '' }}
            <button type="button" id="print-button">{{ __('print.print') }}</button>
            @if ($pdfUrl ?? null)
                <a href="{{ $pdfUrl }}">{{ __('print.pdf') }}</a>
            @endif
            @if (session('pdf_unavailable'))
                <span class="notice" role="alert">{{ __('print.pdf_unavailable') }}</span>
            @endif
        </div>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            document.getElementById('print-button').addEventListener('click', () => window.print());
        </script>
    @endunless

    {{ $slot }}
</div>
<div class="footer {{ ($confidential ?? null) ? 'confidential' : '' }}">
    @if ($confidential ?? null)
        {{ $confidential }}
    @else
        {{ $footer ?? '' }}
    @endif
</div>
</body>
</html>
