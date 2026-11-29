<?php

// SM-SEC-2026-002 (SEC-004): https en SMARTMAILTO_API_URL. Solo advierte (no rompe consumidores).
// La advertencia es una vez por proceso y URL: cada prueba usa un host distinto.

use Agavesoft\Smartmailto\SmartmailtoClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function insecureClient(string $url): SmartmailtoClient
{
    config(['smartmailto.api_url' => $url]);

    return app(SmartmailtoClient::class);
}

beforeEach(function () {
    Http::fake(['*' => Http::response(['ok' => true], 202)]);
    Log::spy();
});

test('SEC-004: con http fuera de local/testing advierte una vez, sin el token, y la llamada sigue', function () {
    app()->detectEnvironment(fn () => 'production');

    insecureClient('http://smartmailto-sec004-a.example.com')->post('track', ['event' => 'x']);
    insecureClient('http://smartmailto-sec004-a.example.com')->post('track', ['event' => 'y']);

    Http::assertSentCount(2);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'http://smartmailto-sec004-a.example.com')
        && str_contains($message, 'https') && ! str_contains($message, 'mf_live_test'))->once();
});

test('SEC-004: con https no advierte', function () {
    app()->detectEnvironment(fn () => 'production');

    insecureClient('https://smartmailto-sec004-b.example.com')->post('track', ['event' => 'x']);

    Log::shouldNotHaveReceived('warning');
});

test('SEC-004: hosts locales y ambientes local/testing no advierten', function (string $env, string $url) {
    app()->detectEnvironment(fn () => $env);

    insecureClient($url)->post('track', ['event' => 'x']);

    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('warning');
})->with([
    'localhost' => ['production', 'http://localhost:8000'],
    'loopback' => ['production', 'http://127.0.0.1:8080'],
    'herd .test' => ['production', 'http://smartmailto-sec004.test'],
    '.localhost' => ['production', 'http://api.sec004.localhost'],
    'ambiente local' => ['local', 'http://smartmailto-sec004-c.example.com'],
    'ambiente testing' => ['testing', 'http://smartmailto-sec004-d.example.com'],
]);
