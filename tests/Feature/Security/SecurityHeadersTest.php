<?php

use App\Filament\InitialsAvatarProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cspDirective(string $policy, string $name): string
{
    foreach (explode(';', $policy) as $directive) {
        $directive = trim($directive);
        if (str_starts_with($directive, $name.' ')) {
            return $directive;
        }
    }

    return '';
}

it('sends a strict content security policy with a nonce', function () {
    $response = $this->get('/login')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $policy, $match);

    expect($match)->not->toBeEmpty()
        ->and(cspDirective($policy, 'script-src'))->not->toContain('unsafe-inline')
        ->and(cspDirective($policy, 'script-src'))->not->toContain('unsafe-eval')
        ->and($policy)->toContain("frame-ancestors 'none'")
        ->and($policy)->toContain("object-src 'none'")
        ->and($response->getContent())->toContain('<script nonce="'.$match[1].'">');

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('uses a new nonce for every request', function () {
    $first = $this->get('/login')->headers->get('Content-Security-Policy');
    $second = $this->get('/login')->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

it('allows eval only in the admin panel', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);

    $policy = (string) $this->actingAs($admin)->get('/admin/login')->headers->get('Content-Security-Policy');

    expect(cspDirective($policy, 'script-src'))->toContain("'unsafe-eval'");
});

it('allows the browser to reach Reverb', function () {
    config(['votometer.reverb_client' => ['key' => 'k', 'host' => 'votometer.example.ch', 'port' => 443, 'scheme' => 'https']]);

    $response = $this->get('/login');

    expect(cspDirective((string) $response->headers->get('Content-Security-Policy'), 'connect-src'))
        ->toContain('wss://votometer.example.ch:443');
    $response->assertSee('<meta name="reverb" data-key="k" data-host="votometer.example.ch" data-port="443" data-scheme="https">', false);
});

it('falls back to the request host for Reverb', function () {
    config(['votometer.reverb_client' => ['key' => 'k', 'host' => null, 'port' => null, 'scheme' => 'https']]);

    $this->get('http://votometer.test/login')
        ->assertSee('data-host="votometer.test" data-port="443"', false);
});

it('sends HSTS only over HTTPS', function () {
    $this->get('http://votometer.test/login')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://votometer.test/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('can be switched off', function () {
    config(['votometer.csp' => false]);

    $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Frame-Options', 'DENY');
});

it('lets the Horizon dashboard run its inline script', function () {
    $policy = (string) $this->get('/horizon/dashboard')->headers->get('Content-Security-Policy');

    expect(cspDirective($policy, 'script-src'))->toBe("script-src 'self' 'unsafe-inline' 'unsafe-eval'");
});

it('draws admin avatars locally instead of asking ui-avatars.com', function () {
    $user = User::factory()->create(['name' => 'Lea Brunner']);

    $url = (new InitialsAvatarProvider)->get($user);

    expect($url)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($url, strlen('data:image/svg+xml;base64,'))))->toContain('>LB</text>');
});
