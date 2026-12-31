<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Controller\SubmitController;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Submit\Binding;
use Bfforms\Submit\RateLimiter;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use Bfforms\Submit\SubmitResult;
use Bfforms\WordPress\Cf7\Cf7Adapter;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

require_once __DIR__ . '/../Support/YoothemeHttp.php';
require_once __DIR__ . '/../Support/Cf7Fakes.php';

const WORKER_SECRET = 'sfwd_controller-test-secret';

/** A controller on a Contact Form 7 form, with the Worker's secret set and a limiter that says $allow. */
function controllerFixture(bool $allow = true): array
{
    $source = cf7source(['556' => contactForm()]);
    $signer = new Signer('test-secret-0123456789abcdef');
    $limiter = new class ($allow) implements RateLimiter {
        public array $buckets = [];

        public function __construct(private bool $allow) {}

        public function hit(string $bucket): bool
        {
            $this->buckets[] = $bucket;

            return $this->allow;
        }
    };
    $trust = new class implements ForwardTrust {
        public function verify(#[\SensitiveParameter] string $candidate): bool
        {
            return $candidate === WORKER_SECRET;
        }
    };
    $log = new ArrayObject();
    $write = function (string $level, array $context) use ($log): void {
        $log[] = [$level, $context];
    };
    $handler = new SubmitHandler((new AdapterRegistry())->add(new Cf7Adapter($source)), $signer, $limiter, $write);

    return [new SubmitController($handler, $trust, $write, $signer, null, $limiter), $source, $signer, $log, $limiter];
}

/** What a page posts for the contact form, rendered $age seconds ago. */
function posted(Signer $signer, int $age = 10): array
{
    $binding = new Binding('cf7', '556', 'key1');

    return [
        '_bf_form' => $signer->signBinding($binding),
        '_bf_t' => $signer->signTime(time() - $age, $binding),
        '_bf_hp' => '',
        '_bf_key' => 'key1',
        'f' => ['your-name' => 'Ada', 'your-email' => 'ada@example.com', 'topic' => 'Sales', 'your-message' => 'Hello there, long enough.'],
    ];
}

it('sends a form and answers the script in JSON', function () {
    [$controller, $source, $signer, , $limiter] = controllerFixture();
    $answer = $controller->submit(new Request(['Accept' => 'text/html, application/json'], posted($signer)), new Response());

    expect($answer->status)->toBe(200)
        ->and($answer->data['status'])->toBe('sent')
        ->and($source->submitted['your-email'])->toBe('ada@example.com')
        // Counted under the address the request came from (the double's REMOTE_ADDR), never under an empty one.
        ->and($limiter->buckets)->toBe([$signer->digest('203.0.113.9|cf7|556')]);
});

it('refuses a wrong forward secret before anything else, with 401', function () {
    [$controller, $source, $signer, $log, $limiter] = controllerFixture();
    $request = new Request(['Accept' => 'application/json', ForwardTrust::HEADER => 'guess'], posted($signer));
    $answer = $controller->submit($request, new Response());

    expect($answer->status)->toBe(401)
        ->and($answer->data)->toBe(['status' => 'error', 'message' => 'Forward secret rejected.', 'errors' => []])
        ->and($source->submitted)->toBeNull()
        ->and($limiter->buckets)->toBe(['log|forward.secret_rejected'])
        ->and($log->getArrayCopy())->toBe([['warning', ['event' => 'bfforms.forward.secret_rejected']]]);
});

it('stops logging wrong forward secrets when the limiter says so, and still refuses', function () {
    [$controller, $source, $signer, $log] = controllerFixture(allow: false);
    $answer = $controller->submit(new Request(['Accept' => 'application/json', ForwardTrust::HEADER => 'guess'], posted($signer)), new Response());

    expect($answer->status)->toBe(401)->and($source->submitted)->toBeNull()->and($log->getArrayCopy())->toBe([]);
});

it('lets only the Worker replay an old form', function (array $headers, bool $accepted) {
    [$controller, $source, $signer] = controllerFixture();
    $old = posted($signer, SubmitHandler::MAX_AGE_SECONDS + 60);
    $controller->submit(new Request(['Accept' => 'application/json'] + $headers, $old), new Response());

    expect($source->submitted !== null)->toBe($accepted);
})->with([
    'a visitor' => [[], false],
    'a visitor who sends the replay header' => [[ForwardTrust::REPLAY_HEADER => '1'], false],
    'the Worker' => [[ForwardTrust::HEADER => WORKER_SECRET], true],
    'the Worker, from its queue' => [[ForwardTrust::HEADER => WORKER_SECRET, ForwardTrust::REPLAY_HEADER => '1'], true],
]);

it('skips the limiter only for the Worker\'s replay', function (array $headers, bool $counted) {
    [$controller, $source, $signer, , $limiter] = controllerFixture();
    $controller->submit(new Request(['Accept' => 'application/json'] + $headers, posted($signer)), new Response());

    expect($limiter->buckets !== [])->toBe($counted)->and($source->submitted)->not->toBeNull();
})->with([
    'a visitor who sends the replay header' => [[ForwardTrust::REPLAY_HEADER => '1'], true],
    'the Worker, live' => [[ForwardTrust::HEADER => WORKER_SECRET], true],
    'the Worker, another header value' => [[ForwardTrust::HEADER => WORKER_SECRET, ForwardTrust::REPLAY_HEADER => 'yes'], true],
    'the Worker, from its queue' => [[ForwardTrust::HEADER => WORKER_SECRET, ForwardTrust::REPLAY_HEADER => '1'], false],
]);

it('answers a body that is no form as an error, never as a crash', function () {
    [$controller, $source] = controllerFixture();
    $answer = $controller->submit(new Request(['Accept' => 'application/json'], 'not an array'), new Response());

    expect($answer->status)->toBe(400)->and($answer->data['status'])->toBe('error')->and($source->submitted)->toBeNull();
});

it('hands out a fresh stamp for a form it signed, and never lets a cache keep it', function () {
    [$controller, , $signer] = controllerFixture();
    $binding = new Binding('cf7', '556', 'key1');
    $answer = $controller->stamp(new Request([], [], ['b' => $signer->signBinding($binding)]), new Response());

    expect($answer->status)->toBe(200)
        ->and($answer->headers['Cache-Control'])->toBe('no-store, private')
        ->and(array_keys($answer->data))->toBe(['stamp'])
        ->and(time() - (int) $signer->verifyTime($answer->data['stamp'], $binding))->toBeLessThan(5)
        ->and($signer->verifyTime($answer->data['stamp'], new Binding('cf7', '557', 'key1')))->toBeNull();
});

it('refuses a stamp for a form it did not sign', function (mixed $token) {
    [$controller] = controllerFixture();
    $answer = $controller->stamp(new Request([], [], $token === null ? [] : ['b' => $token]), new Response());

    expect($answer->status)->toBe(400)
        ->and($answer->data)->toBe(['error' => 'Unknown form.'])
        ->and($answer->headers['Cache-Control'])->toBe('no-store, private');
})->with([
    'nothing' => [null],
    'a forged token' => ['forged.token'],
    'a list' => [['a', 'b']],
    'a token of another site' => [(new Signer('another-secret-0123456789abcdef'))->signBinding(new Binding('cf7', '556', 'key1'))],
]);

it('answers the script with the status of the result, or the one it is given', function () {
    $json = new Request(['Accept' => 'application/json']);

    expect(SubmitController::answer($json, new Response(), SubmitResult::invalid('No', ['your-name' => 'Required']))->status)->toBe(422)
        ->and(SubmitController::answer($json, new Response(), SubmitResult::rateLimited('Later'))->status)->toBe(429)
        ->and(SubmitController::answer($json, new Response(), SubmitResult::error('No'), 500)->status)->toBe(500)
        ->and(SubmitController::answer($json, new Response(), SubmitResult::invalid('No', ['your-name' => 'Required']))->data)
        ->toBe(['status' => 'invalid', 'message' => 'No', 'errors' => ['your-name' => 'Required']]);
});

it('sends a browser without the script back to its own page, with the answer and the form to scroll to', function () {
    $request = new Request(['Referer' => 'https://example.com/contact?a=1#top'], ['_bf_key' => 'key1']);
    $answer = SubmitController::answer($request, new Response(), SubmitResult::sent());

    expect($answer->status)->toBe(303)
        ->and($answer->headers['Location'])->toBe('https://example.com/contact?a=1&bf_status=sent&bf_form=key1#bf-key1')
        ->and($answer->data)->toBeNull();
});

it('never sends a browser to another site', function (array $headers) {
    $answer = SubmitController::answer(new Request($headers, ['_bf_key' => 'key1']), new Response(), SubmitResult::error('No'));

    expect($answer->status)->toBe(303)->and($answer->headers['Location'])->toBe('/?bf_status=error&bf_form=key1#bf-key1');
})->with([
    'another host' => [['Referer' => 'https://evil.example/contact']],
    'a host that only starts like ours' => [['Referer' => 'https://example.com.evil.example/contact']],
    'our host in the path' => [['Referer' => 'https://evil.example/example.com']],
    'no host' => [['Referer' => '/contact']],
    'no referer' => [[]],
    'not an address' => [['Referer' => 'http:///']],
]);

it('goes back without a form name when the body carries none', function (mixed $body) {
    $answer = SubmitController::answer(new Request(['Referer' => 'https://example.com/contact'], $body), new Response(), SubmitResult::error('No'));

    expect($answer->headers['Location'])->toBe('https://example.com/contact?bf_status=error&bf_form=');
})->with([
    'no body' => [null],
    'no key' => [[]],
    'a key that is a list' => [['_bf_key' => ['a']]],
]);
