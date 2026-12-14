<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Where the browser reaches Reverb. Read at runtime, not baked into the Vite
 * build, so one Docker image works on any domain (D-067). In production the
 * host's Caddy forwards /app to Reverb on the app's own domain and port 443.
 */
final class ReverbClient
{
    /**
     * @return array{key: string, host: string, port: int, scheme: string}
     */
    public static function config(Request $request): array
    {
        /** @var array{key: string|null, host: string|null, port: int|string|null, scheme: string|null} $client */
        $client = config('votometer.reverb_client');

        return [
            'key' => (string) $client['key'],
            'host' => filled($client['host']) ? (string) $client['host'] : $request->getHost(),
            'port' => (int) ($client['port'] ?: 443),
            'scheme' => $client['scheme'] === 'http' ? 'http' : 'https',
        ];
    }
}
