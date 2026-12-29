<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Controller\PublicEndpoint;
use Bfforms\Controller\SubmitController;
use Bfforms\Forward\NoForwardTrust;
use Bfforms\Submit\NoRateLimit;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use Bfforms\WordPress\Cf7\Cf7Adapter;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

require_once __DIR__ . '/../Support/YoothemeHttp.php';
require_once __DIR__ . '/../Support/Cf7Fakes.php';

const SECRET_TEXT = 'SQLSTATE: ada@example.com at /var/www/private';

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'bfforms');
    ini_set('error_log', $this->log);
    $this->broken = new PublicEndpoint(fn() => throw new RuntimeException(SECRET_TEXT));
});
afterEach(fn() => unlink($this->log));

it('tells the script that nothing was sent when the controller breaks', function () {
    $answer = $this->broken->submit(new Request(['Accept' => 'application/json']), new Response());

    expect($answer->status)->toBe(500)
        ->and($answer->data['status'])->toBe('error')
        ->and($answer->data['message'])->toContain('could not be sent')
        ->and(json_encode($answer->data))->not->toContain('ada@');
});

it('sends a browser without the script back to its page with the error', function () {
    $answer = $this->broken->submit(new Request(['Referer' => 'https://example.com/contact'], ['_bf_key' => 'key1']), new Response());

    expect($answer->status)->toBe(303)
        ->and($answer->headers['Location'])->toStartWith('https://example.com/contact?')
        ->and($answer->headers['Location'])->toContain('bf_status=error')->toContain('bf_form=key1');
});

it('answers the stamp route without the exception text', function () {
    $answer = $this->broken->stamp(new Request(), new Response());

    expect($answer->status)->toBe(500)->and(json_encode($answer->data))->not->toContain('ada@')
        ->and($answer->headers['Cache-Control'])->toContain('no-store');
});

it('logs what broke and where, never the message', function () {
    $this->broken->submit(new Request(['Accept' => 'application/json']), new Response());
    $line = (string) file_get_contents($this->log);

    expect($line)->toContain('bfforms.submit.failed')->toContain('RuntimeException')->toContain('PublicEndpointTest.php:')
        ->and($line)->not->toContain('ada@')->not->toContain('/var/www');
});

it('passes a working controller through', function () {
    $signer = new Signer('test-secret-0123456789abcdef');
    $handler = new SubmitHandler((new AdapterRegistry())->add(new Cf7Adapter(cf7source(['556' => contactForm()]))), $signer, new NoRateLimit());
    $endpoint = new PublicEndpoint(fn() => new SubmitController($handler, new NoForwardTrust(), fn() => null, $signer));
    $answer = $endpoint->submit(new Request(['Accept' => 'application/json'], ['_bf_form' => 'forged']), new Response());

    expect($answer->status)->toBeLessThan(500)->and($answer->data['status'])->toBe('error')
        ->and(file_get_contents($this->log))->toBe('');
});
