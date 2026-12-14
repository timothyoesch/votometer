<?php

namespace App\Http\Middleware;

use App\Support\ReverbClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content Security Policy and other security headers (PLAN.md §8, D-068).
 *
 * Scripts need a per-request nonce, which Vite, Filament and Livewire all
 * pick up from Vite::cspNonce(). The admin panel also needs 'unsafe-eval'
 * (Alpine); the app itself does not. Inline styles stay allowed: Vue and
 * the UI components set style attributes.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;

        if (config('votometer.csp')) {
            $headers->set('Content-Security-Policy', $this->policy($request, $nonce));
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function policy(Request $request, string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'"];
        $style = ["'self'", "'unsafe-inline'"];
        $img = ["'self'", 'data:', 'blob:'];
        $font = ["'self'", 'data:'];
        $connect = ["'self'", $this->websocketOrigin($request)];

        if ($request->is('admin', 'admin/*')) {
            $script[] = "'unsafe-eval'";
        }

        // Horizon's dashboard (super admins only) has an inline script without
        // a nonce and compiles Vue templates at runtime. A nonce would disable
        // 'unsafe-inline', so it gets none. Its Bunny font stays blocked.
        if ($request->is('horizon', 'horizon/*')) {
            $script = ["'self'", "'unsafe-inline'", "'unsafe-eval'"];
        }

        // Vite dev server (local development only).
        if (is_file(public_path('hot'))) {
            $hot = rtrim(trim((string) file_get_contents(public_path('hot'))), '/');
            $script[] = $hot;
            $style[] = $hot;
            $img[] = $hot;
            $font[] = $hot;
            $connect[] = $hot;
            $connect[] = (string) preg_replace('#^http#', 'ws', $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            'img-src '.implode(' ', $img),
            'font-src '.implode(' ', $font),
            'connect-src '.implode(' ', array_unique($connect)),
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    private function websocketOrigin(Request $request): string
    {
        $client = ReverbClient::config($request);
        $scheme = $client['scheme'] === 'https' ? 'wss' : 'ws';

        return "{$scheme}://{$client['host']}:{$client['port']}";
    }
}
