<?php

// Entrega y reintentos: solo lo transitorio se reintenta; un rechazo dispara
// SmartmailtoDeliveryFailed; con enabled=false no se hace nada; todo se encola tras commit.

use Agavesoft\Smartmailto\Events\SmartmailtoDeliveryFailed;
use Agavesoft\Smartmailto\Exceptions\SmartmailtoException;
use Agavesoft\Smartmailto\Facades\Smartmailto;
use Agavesoft\Smartmailto\Identity;
use Agavesoft\Smartmailto\Jobs\DeliverToSmartmailto;
use Agavesoft\Smartmailto\SmartmailtoClient;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

function runDelivery(DeliverToSmartmailto $job): Job
{
    $queueJob = Mockery::mock(Job::class)->shouldIgnoreMissing();
    $job->setJob($queueJob);
    $job->handle(app(SmartmailtoClient::class));

    return $queueJob;
}

test('por default la llamada se encola despues del commit', function () {
    Queue::fake();

    Smartmailto::track('orden_creada', Identity::guest('a@example.com'), eventId: 'ff:orden_creada:1');

    Queue::assertPushed(DeliverToSmartmailto::class, fn ($job) => $job->endpoint === 'track' && $job->afterCommit === true && $job->key === 'ff:orden_creada:1');
});

test('con enabled=false no se encola ni se construye el cliente', function () {
    config(['smartmailto.enabled' => false, 'smartmailto.api_token' => null]);
    Queue::fake();

    expect(Smartmailto::track('x', Identity::guest('a@example.com'), eventId: 'k'))->toBeNull();
    Queue::assertNothingPushed();
});

test('un error de conexion se relanza para que la cola reintente', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7'));

    expect(fn () => runDelivery(new DeliverToSmartmailto('track', ['event' => 'x'])))
        ->toThrow(SmartmailtoException::class);
});

test('un 5xx se relanza para reintentar', function () {
    Http::fake(['*' => Http::response([], 503)]);

    expect(fn () => runDelivery(new DeliverToSmartmailto('track', ['event' => 'x'])))
        ->toThrow(fn (SmartmailtoException $e) => expect($e->transient)->toBeTrue()->and($e->status)->toBe(503));
});

test('un 429 respeta Retry-After liberando el job', function () {
    Http::fake(['*' => Http::response([], 429, ['Retry-After' => '42'])]);

    $queueJob = runDelivery(new DeliverToSmartmailto('track', ['event' => 'x']));

    $queueJob->shouldHaveReceived('release')->with(42);
});

test('un 422 no se reintenta y avisa con SmartmailtoDeliveryFailed', function () {
    Event::fake([SmartmailtoDeliveryFailed::class]);
    Http::fake(['*' => Http::response(['error' => 'email_required', 'field' => 'email'], 422)]);

    $queueJob = runDelivery(new DeliverToSmartmailto('track', ['event' => 'x'], key: 'ff:x:1'));
    $queueJob->shouldHaveReceived('fail');

    (new DeliverToSmartmailto('track', ['event' => 'x'], key: 'ff:x:1'))
        ->failed(SmartmailtoException::rejected('rejected', 422, ['error' => 'email_required']));

    Event::assertDispatched(SmartmailtoDeliveryFailed::class, fn ($e) => $e->key === 'ff:x:1' && $e->status === 422);
});

test('los items invalidos de un lote se reportan uno por uno', function () {
    Event::fake([SmartmailtoDeliveryFailed::class]);
    Http::fake(['*' => Http::response(['results' => [
        ['index' => 0, 'status' => 'accepted', 'id' => 1],
        ['index' => 1, 'status' => 'invalid', 'errors' => ['email' => ['required']]],
    ]], 207)]);

    runDelivery(new DeliverToSmartmailto('batch', ['backfill' => true, 'items' => [
        ['type' => 'track', 'event_id' => 'ff:a:1'], ['type' => 'track', 'event_id' => 'ff:a:2'],
    ]]));

    Event::assertDispatchedTimes(SmartmailtoDeliveryFailed::class, 1);
    Event::assertDispatched(SmartmailtoDeliveryFailed::class, fn ($e) => $e->key === 'ff:a:2');
});

test('sin credenciales la llamada sincrona falla con mensaje claro', function () {
    config(['smartmailto.queue' => false, 'smartmailto.api_token' => null]);

    expect(fn () => Smartmailto::identify(Identity::user(1, 'a@example.com')))
        ->toThrow(SmartmailtoException::class, 'not configured');
});

test('el fake registra las llamadas sin red', function () {
    Http::fake();
    $fake = Smartmailto::fake();

    Smartmailto::track('orden_pagada', Identity::user(7, 'a@example.com'), ['timbres' => 50], eventId: 'ff:orden_pagada:9');
    Smartmailto::send('recibo', Identity::user(7), [], idempotencyKey: 'ff:recibo:9');

    $fake->assertTracked('orden_pagada', fn ($body) => $body['properties']['timbres'] === 50);
    $fake->assertSent('recibo');
    $fake->assertNotTracked('orden_creada');
    Http::assertNothingSent();
});

test('un item con error del servidor reintenta el lote completo', function () {
    Http::fake(['*' => Http::response(['results' => [
        ['index' => 0, 'status' => 'accepted', 'id' => 1],
        ['index' => 1, 'status' => 'error', 'error' => 'item_failed'],
    ]], 207)]);

    expect(fn () => runDelivery(new DeliverToSmartmailto('batch', ['items' => [['type' => 'track'], ['type' => 'track']]])))
        ->toThrow(fn (SmartmailtoException $e) => expect($e->transient)->toBeTrue());
});

test('el job no limita excepciones: reintenta hasta retryUntil', function () {
    $job = new DeliverToSmartmailto('track', []);

    expect(property_exists($job, 'maxExceptions') ? $job->maxExceptions : null)->toBeNull()
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addHours(23)->getTimestamp());
});

test('con cola sync una falla no se pierde: dispara SmartmailtoDeliveryFailed', function () {
    config(['queue.default' => 'sync']);
    Event::fake([SmartmailtoDeliveryFailed::class]);
    Http::fake(['*' => Http::response([], 429, ['Retry-After' => '30'])]);

    Smartmailto::track('x', Identity::guest('a@example.com'), eventId: 'ff:x:9');

    Event::assertDispatched(SmartmailtoDeliveryFailed::class, fn ($e) => $e->key === 'ff:x:9' && $e->status === 429);
});

test('el fake ve los track enviados dentro de un lote', function () {
    $fake = Smartmailto::fake();

    Smartmailto::batch(backfill: true)->track('orden_pagada', Identity::guest('a@example.com'), eventId: 'ff:op:1')->dispatch();

    $fake->assertTracked('orden_pagada');
});

test('un envio vencido (410) no se reintenta y avisa para mandarlo directo', function () {
    Event::fake([SmartmailtoDeliveryFailed::class]);
    Http::fake(['*' => Http::response(['error' => 'expired'], 410)]);

    $job = new DeliverToSmartmailto('send', ['template' => 'recibo'], key: 'ff:recibo:9');
    runDelivery($job)->shouldHaveReceived('fail');
    $job->failed(SmartmailtoException::rejected('expired', 410));

    Event::assertDispatched(SmartmailtoDeliveryFailed::class, fn ($e) => $e->key === 'ff:recibo:9' && $e->status === 410);
});

// SM-SEC-2026-002 (SEC-001): el job viaja cifrado con APP_KEY en el backend de la cola (y en failed_jobs).
function sqlQueue(): void
{
    config([
        'queue.connections.database' => ['driver' => 'database', 'connection' => null, 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90, 'after_commit' => false],
        'smartmailto.queue_connection' => 'database',
    ]);
    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
}

test('SEC-001: el payload en la cola no lleva en claro el correo ni los secrets de un solo uso', function () {
    sqlQueue();

    Smartmailto::track('cuenta_creada', Identity::user(7, 'ana.sintetica@example.com'), ['plan' => 'pro'],
        eventId: 'ff:cuenta_creada:7', secrets: ['activation_url' => 'https://ff.test/activar/tok-sintetico-123']);

    $row = DB::table('jobs')->sole();
    $command = json_decode($row->payload, true)['data']['command'];

    expect(DeliverToSmartmailto::class)->toImplement(ShouldBeEncrypted::class)
        ->and($row->payload)->not->toContain('ana.sintetica')->not->toContain('tok-sintetico-123')->not->toContain('cuenta_creada')
        ->and($command)->not->toStartWith('O:');

    $job = unserialize(decrypt($command));
    expect($job)->toBeInstanceOf(DeliverToSmartmailto::class)
        ->and($job->body['email'])->toBe('ana.sintetica@example.com')
        ->and($job->body['secrets'])->toBe(['activation_url' => 'https://ff.test/activar/tok-sintetico-123']);
});

test('SEC-001: el worker entrega el job cifrado y uno encolado en claro antes del cambio', function () {
    sqlQueue();
    Http::fake(['*' => Http::response(['ok' => true], 202)]);

    Smartmailto::track('cuenta_creada', Identity::user(7, 'ana.sintetica@example.com'), eventId: 'ff:cuenta_creada:7');
    Smartmailto::track('cuenta_creada', Identity::user(8, 'beto.sintetico@example.com'), eventId: 'ff:cuenta_creada:8');

    // El segundo simula un job de una version anterior del SDK: comando serializado sin cifrar.
    $legacy = DB::table('jobs')->orderByDesc('id')->first();
    $payload = json_decode($legacy->payload, true);
    $payload['data']['command'] = serialize(unserialize(decrypt($payload['data']['command'])));
    DB::table('jobs')->where('id', $legacy->id)->update(['payload' => json_encode($payload)]);

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request['event_id'] === 'ff:cuenta_creada:8');
});
