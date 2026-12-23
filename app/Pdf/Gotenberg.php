<?php

namespace App\Pdf;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Turns finished HTML into an A4 PDF (D-099). Gotenberg gets the whole
 * document, never a URL, and may load nothing else.
 */
class Gotenberg
{
    public function enabled(): bool
    {
        return filled(config('votometer.gotenberg.url'));
    }

    /**
     * @throws PdfUnavailable when Gotenberg is off, unreachable or fails
     */
    public function render(string $html): string
    {
        if (! $this->enabled()) {
            throw new PdfUnavailable('Gotenberg is not configured.');
        }

        try {
            return Http::timeout((int) config('votometer.gotenberg.timeout'))
                ->attach('files', $html, 'index.html')
                ->post(rtrim((string) config('votometer.gotenberg.url'), '/').'/forms/chromium/convert/html', [
                    // A4 in inches; margins come from the page's own @page rule.
                    'paperWidth' => '8.27',
                    'paperHeight' => '11.7',
                    'marginTop' => '0',
                    'marginBottom' => '0',
                    'marginLeft' => '0',
                    'marginRight' => '0',
                    'preferCssPageSize' => 'true',
                    'printBackground' => 'true',
                ])
                ->throw()
                ->body();
        } catch (ConnectionException|RequestException $e) {
            report($e);

            throw new PdfUnavailable('Gotenberg failed.', previous: $e);
        }
    }
}
