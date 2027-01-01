<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Submit\Binding;
use Bfforms\Submit\RateLimiter;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use Bfforms\Submit\SubmitInput;
use Bfforms\WordPress\Cf7\Cf7Adapter;
use Bfforms\WordPress\Fluent\FluentAdapter;

require_once __DIR__ . '/../Support/Cf7Fakes.php';
require_once __DIR__ . '/../Support/FluentFakes.php';

const NOW = 1_800_000_000;

/** @return array{SubmitHandler, object, Signer, list<array{string, array}>} */
function handlerFixture(bool $allow = true): array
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
    $log = new ArrayObject();
    $handler = new SubmitHandler(
        (new AdapterRegistry())->add(new Cf7Adapter($source)),
        $signer,
        $limiter,
        function (string $level, array $context) use ($log): void {
            $log[] = [$level, $context];
        },
    );

    return [$handler, $source, $signer, $log, $limiter];
}

function post(Signer $signer, array $overrides = [], string $formId = '556'): array
{
    return array_replace([
        '_bf_form' => $signer->signBinding(new Binding('cf7', $formId, 'key1')),
        '_bf_t' => $signer->signTime(NOW - 10, new Binding('cf7', $formId, 'key1')),
        '_bf_hp' => '',
        'f' => [
            'your-name' => 'Ada',
            'your-email' => 'ada@example.com',
            'interests' => ['Design', 'Code'],
            'your-message' => 'Hello there, long enough.',
            'consent' => '1',
            'evil' => 'not in the schema',
            'attachment' => 'unsupported field',
        ],
    ], $overrides);
}

it('submits schema fields through the plugin and returns its confirmation', function () {
    [$handler, $source, $signer] = handlerFixture();
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));

    expect($result->status)->toBe('sent')
        ->and($result->message)->toBe('Thank you for your message. It has been sent.')
        ->and($source->submitted['your-name'])->toBe('Ada')
        ->and($source->submitted['interests'])->toBe(['Design', 'Code'])
        ->and($source->submitted['topic'])->toBe('')                  // missing → empty, plugin validates
        ->and($source->submitted)->not->toHaveKey('evil')            // unknown keys never reach the plugin
        ->and($source->submitted)->not->toHaveKey('attachment');     // unsupported field
});

it('passes only the plugin token fields through, untouched', function () {
    [$handler, $source, $signer] = handlerFixture();
    $handler->handle(SubmitInput::fromPost(post($signer, [
        '_wpcf7_turnstile_response' => 'tok-123',
        '_wpnonce' => 'n0nce',
        '_wpcf7_skip' => 'x',
        'skip_mail' => '1',
    ]), '203.0.113.9', NOW));

    expect($source->submitted['_wpcf7_turnstile_response'])->toBe('tok-123')
        ->and($source->submitted['_wpnonce'])->toBe('n0nce')
        ->and($source->submitted)->not->toHaveKeys(['_wpcf7_skip', 'skip_mail']);
});

it('tells the plugin the visitor\'s address, where a trusted proxy hides it', function () {
    $source = ffsource(['556' => ffForm()]);
    $signer = new Signer('test-secret-0123456789abcdef');
    $allow = new class implements RateLimiter {
        public function hit(string $bucket): bool
        {
            return true;
        }
    };
    $binding = new Binding('fluentform', '556', 'key1');
    $handler = new SubmitHandler((new AdapterRegistry())->add(new FluentAdapter($source)), $signer, $allow);
    $handler->handle(SubmitInput::fromPost(['_bf_form' => $signer->signBinding($binding), '_bf_t' => $signer->signTime(NOW - 10, $binding), 'f' => ['heard' => 'x', 'email' => 'a@b.dev']], '203.0.113.9', NOW));

    expect($source->submittedIp)->toBe('203.0.113.9')
        ->and($source->submitted['email'])->toBe('a@b.dev')
        // No field of the bridge's form: what comes under its name is dropped.
        ->and($source->submitted['heard'])->toBe('');
});

it('maps plugin validation errors onto field ids', function () {
    [$handler, $source, $signer] = handlerFixture();
    $source->result = [
        'status' => 'validation_failed',
        'message' => 'One or more fields have an error.',
        'invalid_fields' => [
            'your-email' => ['reason' => 'Please enter an email address.', 'idref' => null],
            'ghost' => ['reason' => 'not ours', 'idref' => null],
        ],
    ];
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));

    expect($result->status)->toBe('invalid')
        ->and($result->httpStatus())->toBe(422)
        ->and($result->errors)->toBe(['your-email' => 'Please enter an email address.']);
});

it('reports the plugin spam verdict as an error with the plugin message', function () {
    [$handler, $source, $signer] = handlerFixture();
    $source->result = ['status' => 'spam', 'message' => 'There was an error trying to send your message.'];

    expect($handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW))->toArray())
        ->toBe(['status' => 'error', 'message' => 'There was an error trying to send your message.', 'errors' => []]);
});

// --- Our own anti-spam layer: each check rejects before the plugin is ever called. ---

it('fakes success for a filled honeypot without calling the plugin', function () {
    [$handler, $source, $signer] = handlerFixture();
    $result = $handler->handle(SubmitInput::fromPost(post($signer, ['_bf_hp' => 'http://spam']), '1.2.3.4', NOW));

    expect($result->status)->toBe('sent')->and($source->submitted)->toBeNull();
});

it('rejects a forged, missing or foreign binding', function (array $overrides) {
    [$handler, $source, $signer] = handlerFixture();
    $result = $handler->handle(SubmitInput::fromPost(post($signer, $overrides), '1.2.3.4', NOW));

    expect($result->status)->toBe('error')->and($source->submitted)->toBeNull();
})->with([
    'missing' => [['_bf_form' => '']],
    'garbage' => [['_bf_form' => 'abc.def']],
    'other secret' => [['_bf_form' => (new Signer('another-secret-0123456789'))->signBinding(new Binding('cf7', '556', 'k'))]],
]);

it('rejects submissions faster than the minimum fill time or without a valid stamp', function (?int $age) {
    [$handler, $source, $signer] = handlerFixture();
    $stamp = $age === null ? 'forged.token' : $signer->signTime(NOW - $age, new Binding('cf7', '556', 'key1'));
    $result = $handler->handle(SubmitInput::fromPost(post($signer, ['_bf_t' => $stamp]), '1.2.3.4', NOW));

    expect($result->status)->toBe('error')->and($source->submitted)->toBeNull();
})->with(['instant' => 0, 'two seconds' => 2, 'forged' => null]);

it('refuses a stamp issued for another form', function () {
    [$handler, $source, $signer] = handlerFixture();
    $stamp = $signer->signTime(NOW - 10, new Binding('cf7', '999', 'key1'));
    $result = $handler->handle(SubmitInput::fromPost(post($signer, ['_bf_t' => $stamp]), '1.2.3.4', NOW));

    expect($result->status)->toBe('error')->and($source->submitted)->toBeNull();
});

it('refuses an expired stamp, except from the static export Worker', function (bool $forwarded, bool $replay, bool $accepted) {
    [$handler, $source, $signer, $log] = handlerFixture();
    $stamp = $signer->signTime(NOW - SubmitHandler::MAX_AGE_SECONDS - 1, new Binding('cf7', '556', 'key1'));
    $result = $handler->handle(SubmitInput::fromPost(post($signer, ['_bf_t' => $stamp]), '1.2.3.4', NOW, $replay, [], $forwarded));

    expect($source->submitted !== null)->toBe($accepted)
        ->and(in_array('bfforms.submit.expired', array_column(array_column($log->getArrayCopy(), 1), 'event'), true))->toBe(!$accepted);
})->with([
    'live visitor' => [false, false, false],
    'forwarded' => [true, false, true],
    'replay' => [false, true, true],
]);

it('counts IPv6 visitors by their /64 network', function () {
    expect(SubmitHandler::network('2001:db8:1:2:aaaa::1'))->toBe('2001:db8:1:2::/64')
        ->and(SubmitHandler::network('2001:db8:1:2:ffff:ffff:ffff:fffe'))->toBe('2001:db8:1:2::/64')
        ->and(SubmitHandler::network('198.51.100.7'))->toBe('198.51.100.7')
        ->and(SubmitHandler::network(''))->toBe('');
});

it('counts an IPv4-mapped IPv6 address (dual-stack socket) as its IPv4 address, not as ::/64', function () {
    expect(SubmitHandler::network('::ffff:203.0.113.7'))->toBe('203.0.113.7')
        ->and(SubmitHandler::network('::ffff:198.51.100.8'))->toBe('198.51.100.8')
        ->and(\Bfforms\Forward\TrustedProxies::parse('10.0.0.0/8')->contains('::ffff:10.1.2.3'))->toBeTrue()
        ->and(\Bfforms\Forward\TrustedProxies::parse('10.0.0.0/8')->contains('::ffff:11.1.2.3'))->toBeFalse();
});

it('rate-limits per hashed IP and form, without storing the IP', function () {
    [$handler, $source, $signer, $log, $limiter] = handlerFixture(allow: false);
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '198.51.100.7', NOW));

    expect($result->status)->toBe('rate_limited')
        ->and($result->httpStatus())->toBe(429)
        ->and($source->submitted)->toBeNull()
        ->and($limiter->buckets[0])->toMatch('/^[0-9a-f]{64}$/')
        ->and(json_encode($log->getArrayCopy()))->not->toContain('198.51.100.7');
});

it('skips the limiter for a replay from the Worker queue, but still verifies everything else', function () {
    [$handler, $source, $signer, $log, $limiter] = handlerFixture(allow: false);
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '10.0.0.1', NOW, replay: true));

    expect($result->status)->not->toBe('rate_limited')
        ->and($limiter->buckets)->toBe([])
        ->and($source->submitted)->not->toBeNull();

    // A replayed submission with a forged binding is still refused.
    $forged = $handler->handle(SubmitInput::fromPost(post($signer, ['_bf_form' => 'forged.token']), '10.0.0.1', NOW, replay: true));
    expect($forged->status)->toBe('error');
});

it('answers a deleted form without calling anything', function () {
    [$handler, $source, $signer] = handlerFixture();
    $result = $handler->handle(SubmitInput::fromPost(post($signer, formId: '999'), '1.2.3.4', NOW));

    expect($result->toArray()['message'])->toBe('This form is no longer available.');
});

it('never logs field values', function () {
    [$handler, , $signer, $log] = handlerFixture();
    $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));

    expect(json_encode($log->getArrayCopy()))->not->toContain('ada@example.com')->not->toContain('Ada');
});

it('hands the files of file fields to the plugin, one per single field, and nothing else', function () {
    [$handler, $source, $signer] = handlerFixture();
    // $_FILES['f'] as PHP builds it for f[attachment] (a file field), f[your-name] (not one)
    // and f[ghost] (not in the schema).
    $phpFiles = [
        'name' => ['attachment' => 'cv.pdf', 'your-name' => 'x.txt', 'ghost' => 'g.txt'],
        'type' => ['attachment' => 'application/pdf', 'your-name' => 'text/plain', 'ghost' => 'text/plain'],
        'tmp_name' => ['attachment' => '/tmp/phpA', 'your-name' => '/tmp/phpB', 'ghost' => '/tmp/phpC'],
        'error' => ['attachment' => 0, 'your-name' => 0, 'ghost' => 0],
        'size' => ['attachment' => 1234, 'your-name' => 5, 'ghost' => 5],
    ];
    $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW, false, $phpFiles));

    expect($source->submittedFiles)->toBe(['attachment' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/phpA', 'error' => 0, 'size' => 1234]])
        ->and($source->submitted)->not->toHaveKey('attachment');
});

it('normalises PHP\'s $_FILES[f] shape, single and multiple, and drops empty slots', function () {
    $files = Bfforms\Submit\UploadedFile::fromPhp([
        'name' => ['one' => 'a.pdf', 'many' => ['b.png', '', 'c.png'], 'empty' => ''],
        'type' => ['one' => 'application/pdf', 'many' => ['image/png', '', 'image/png'], 'empty' => ''],
        'tmp_name' => ['one' => '/tmp/1', 'many' => ['/tmp/2', '', '/tmp/3'], 'empty' => ''],
        'error' => ['one' => 0, 'many' => [0, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_INI_SIZE], 'empty' => UPLOAD_ERR_NO_FILE],
        'size' => ['one' => 10, 'many' => [20, 0, 0], 'empty' => 0],
    ]);

    expect(array_keys($files))->toBe(['one', 'many'])
        ->and($files['one'][0]->toPhp())->toBe(['name' => 'a.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/1', 'error' => 0, 'size' => 10])
        ->and(array_map(fn($f) => [$f->name, $f->error], $files['many']))->toBe([['b.png', 0], ['c.png', UPLOAD_ERR_INI_SIZE]])
        ->and(Bfforms\Submit\UploadedFile::fromPhp([]))->toBe([]);
});

it('tells the visitor what it cannot carry instead of sending the rest', function () {
    [$handler, $source, $signer] = handlerFixture();
    $fields = post($signer)['f'];
    $twoFiles = ['name' => ['attachment' => ['a.pdf', 'b.pdf']], 'type' => ['attachment' => ['', '']], 'tmp_name' => ['attachment' => ['/tmp/a', '/tmp/b']],
        'error' => ['attachment' => [0, 0]], 'size' => ['attachment' => [1, 1]]];
    $long = ['f' => ['your-message' => str_repeat('é', SubmitHandler::MAX_VALUE_LENGTH + 1), 'interests' => array_fill(0, 201, 'Code')] + $fields];
    $result = $handler->handle(SubmitInput::fromPost(post($signer, $long), '203.0.113.9', NOW, false, $twoFiles));

    expect($result->status)->toBe('invalid')
        ->and($result->errors)->toEqual([
            'your-message' => 'This text is too long (at most 65535 characters).',
            'interests' => 'Choose at most 200 options.',
            'attachment' => 'Choose one file.',
        ])
        ->and($source->submitted)->toBeNull();

    // A replay from the static export's queue has no visitor left to correct it.
    $handler->handle(SubmitInput::fromPost(post($signer, $long), '10.0.0.1', NOW, true, $twoFiles));
    expect(mb_strlen($source->submitted['your-message']))->toBe(SubmitHandler::MAX_VALUE_LENGTH);
});

it('answers a plugin failure generically and logs no message text', function () {
    [$handler, $source, $signer, $log] = handlerFixture();
    $source->throw = new RuntimeException('Duplicate entry ada@example.com for key email', 1062);
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '1.2.3.4', NOW));
    $entry = array_values(array_filter($log->getArrayCopy(), fn($e) => ($e[1]['event'] ?? '') === 'bfforms.submit.plugin_error'))[0];

    expect($result->status)->toBe('error')
        ->and($result->message)->not->toContain('ada@example.com')
        ->and($entry[1])->toMatchArray(['exception' => RuntimeException::class, 'code' => 1062])
        ->and($entry[1]['at'])->toMatch('/^SubmitHandlerTest\.php:\d+$/')
        ->and(json_encode($log->getArrayCopy()))->not->toContain('ada@example.com');
});

it('stops writing log lines for refusals anyone can repeat', function (array $overrides, string $event) {
    $signer = new Signer('test-secret-0123456789abcdef');
    $limiter = new class implements RateLimiter {
        /** @var array<string, int> */
        public array $hits = [];

        public function hit(string $bucket): bool
        {
            return ($this->hits[$bucket] = ($this->hits[$bucket] ?? 0) + 1) <= 10;
        }
    };
    $events = [];
    $handler = new SubmitHandler(
        (new AdapterRegistry())->add(new Cf7Adapter(cf7source(['556' => contactForm()]))),
        $signer,
        $limiter,
        function (string $level, array $context) use (&$events): void {
            $events[] = $context['event'];
        },
    );
    for ($i = 0; $i < 60; $i++) {
        $handler->handle(SubmitInput::fromPost(post($signer, $overrides), '203.0.113.9', NOW));
    }

    expect(array_count_values($events)[$event])->toBe(10);
})->with([
    'forged' => [['_bf_form' => 'x.y'], 'bfforms.submit.bad_binding'],
    'honeypot' => [['_bf_hp' => 'x'], 'bfforms.submit.honeypot'],
    'too fast' => [['_bf_t' => ''], 'bfforms.submit.too_fast'],
    'rate limited' => [[], 'bfforms.submit.rate_limited'],
]);

it('lets the visitor through when the rate limit cannot be counted, and says so in the log', function () {
    $source = cf7source(['556' => contactForm()]);
    $signer = new Signer('test-secret-0123456789abcdef');
    $log = new ArrayObject();
    $limiter = new class implements RateLimiter {
        public function hit(string $bucket): bool
        {
            throw new RuntimeException('table for 203.0.113.9 is gone');
        }
    };
    $handler = new SubmitHandler((new AdapterRegistry())->add(new Cf7Adapter($source)), $signer, $limiter, function (string $level, array $context) use ($log): void {
        $log[] = [$level, $context];
    });
    $result = $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));

    expect($result->status)->toBe('sent')
        ->and(array_column(array_column($log->getArrayCopy(), 1), 'event'))->toContain('bfforms.ratelimit.unavailable')
        ->and(json_encode($log->getArrayCopy()))->not->toContain('203.0.113.9');
});

it('takes a form filled in three seconds, the shortest time, and refuses one second less', function () {
    [$handler, $source, $signer] = handlerFixture();
    $at = fn(int $age): array => post($signer, ['_bf_t' => $signer->signTime(NOW - $age, new Binding('cf7', '556', 'key1'))]);

    expect(SubmitHandler::MIN_FILL_SECONDS)->toBe(3)
        ->and($handler->handle(SubmitInput::fromPost($at(2), '1.2.3.4', NOW))->message)->toBe('The form was sent too quickly. Wait a moment and try again.')
        ->and($source->submitted)->toBeNull()
        ->and($handler->handle(SubmitInput::fromPost($at(3), '1.2.3.4', NOW))->status)->toBe('sent');
});

it('takes a page that is exactly two days old, and refuses it one second later', function () {
    [$handler, $source, $signer] = handlerFixture();
    $at = fn(int $age): array => post($signer, ['_bf_t' => $signer->signTime(NOW - $age, new Binding('cf7', '556', 'key1'))]);

    expect(SubmitHandler::MAX_AGE_SECONDS)->toBe(2 * 24 * 3600)
        ->and($handler->handle(SubmitInput::fromPost($at(SubmitHandler::MAX_AGE_SECONDS + 1), '1.2.3.4', NOW))->message)->toBe('This page has expired. Reload it and try again.')
        ->and($source->submitted)->toBeNull()
        ->and($handler->handle(SubmitInput::fromPost($at(SubmitHandler::MAX_AGE_SECONDS), '1.2.3.4', NOW))->status)->toBe('sent');
});

it('counts the rate limit for one network, one plugin and one form, under a name only the site can make', function () {
    [$handler, , $signer, , $limiter] = handlerFixture();
    $handler->handle(SubmitInput::fromPost(post($signer), '198.51.100.7', NOW));
    $handler->handle(SubmitInput::fromPost(post($signer), '2001:db8:1:2:aaaa::1', NOW));
    $handler->handle(SubmitInput::fromPost(post($signer), '2001:db8:1:2:bbbb::9', NOW));
    $handler->handle(SubmitInput::fromPost(post($signer, formId: '557'), '198.51.100.7', NOW));

    expect($limiter->buckets)->toBe([
        $signer->digest('198.51.100.7|cf7|556'),
        $signer->digest('2001:db8:1:2::/64|cf7|556'),
        $signer->digest('2001:db8:1:2::/64|cf7|556'), // another address of the same subscriber
        $signer->digest('198.51.100.7|cf7|557'),       // the same visitor on another form
    ]);
});

it('keeps the limits at their edges: 200 choices, 65535 characters, 10 files', function () {
    $fields = (new Cf7Adapter(cf7source(['556' => contactForm()])))->getSchema('556')->fields;
    $file = new Bfforms\Submit\UploadedFile('a.pdf', 'application/pdf', '/tmp/a', 0, 1);
    $many = array_values(array_filter($fields, fn($f) => $f->id === 'attachment'));
    $many[0] = new Bfforms\Schema\Field('attachment', 'file', 'Papers', multiple: true);

    expect(SubmitHandler::tooMuch($fields, ['interests' => array_fill(0, 200, 'Code'), 'your-message' => str_repeat('é', 65535)], ['attachment' => [$file]]))->toBe([])
        ->and(SubmitHandler::tooMuch($fields, ['interests' => array_fill(0, 201, 'Code')], []))->toBe(['interests' => 'Choose at most 200 options.'])
        ->and(SubmitHandler::tooMuch($fields, ['your-message' => str_repeat('é', 65536)], []))->toBe(['your-message' => 'This text is too long (at most 65535 characters).'])
        ->and(SubmitHandler::tooMuch($many, [], ['attachment' => array_fill(0, 10, $file)]))->toBe([])
        ->and(SubmitHandler::tooMuch($many, [], ['attachment' => array_fill(0, 11, $file)]))->toBe(['attachment' => 'Choose at most 10 files.'])
        ->and(count(SubmitHandler::files($many, ['attachment' => array_fill(0, 11, $file)])['attachment']))->toBe(10)
        ->and(count(SubmitHandler::files($fields, ['attachment' => array_fill(0, 3, $file)])['attachment']))->toBe(1);
});

it('gives each field the shape it expects, whatever was posted', function () {
    $fields = (new Cf7Adapter(cf7source(['556' => contactForm()])))->getSchema('556')->fields;
    $values = SubmitHandler::values($fields, [
        'your-name' => ['a', 'list'],                             // a text field takes no list
        'interests' => ['x' => 'Design', 'y' => ['nested'], 'z' => 'Code'], // a list keeps its texts, in order, without keys
        'newsletter' => 'Yes',                                    // one text for a list field
        'consent' => ['1'],                                       // a list of one is a consent
        'topic' => 7,                                             // no text
    ]);

    expect($values['your-name'])->toBe('')
        ->and($values['interests'])->toBe(['Design', 'Code'])
        ->and($values['consent'])->toBe('1')
        ->and($values['topic'])->toBe('')
        ->and(SubmitHandler::values($fields, ['consent' => ['1', '2']])['consent'])->toBe('')
        ->and(SubmitHandler::values($fields, ['consent' => []])['consent'])->toBe('')
        ->and(SubmitHandler::values($fields, ['interests' => array_fill(0, 201, 'Code')])['interests'])->toHaveCount(200)
        ->and(mb_strlen(SubmitHandler::values($fields, ['interests' => [str_repeat('é', 65536)]])['interests'][0]))->toBe(65535);
});

it('writes one log line per submission, with the form and the outcome and no value', function () {
    [$handler, $source, $signer, $log] = handlerFixture();
    $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));
    $source->result = ['status' => 'mail_failed', 'message' => 'There was an error trying to send your message.'];
    $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW));
    $handler->handle(SubmitInput::fromPost(post($signer, formId: '999'), '203.0.113.9', NOW));
    $source->result = ['status' => 'mail_sent', 'message' => 'Thank you.'];
    $handler->handle(SubmitInput::fromPost(post($signer), '203.0.113.9', NOW, replay: true));

    expect($log->getArrayCopy())->toBe([
        ['info', ['provider' => 'cf7', 'form' => '556', 'key' => 'key1', 'event' => 'bfforms.submit', 'status' => 'sent', 'spam' => false]],
        // The plugin could not send: a human must look, so this one is a warning.
        ['warning', ['provider' => 'cf7', 'form' => '556', 'key' => 'key1', 'event' => 'bfforms.submit', 'status' => 'error', 'spam' => false]],
        ['warning', ['provider' => 'cf7', 'form' => '999', 'key' => 'key1', 'event' => 'bfforms.submit.form_missing']],
        ['info', ['provider' => 'cf7', 'form' => '556', 'key' => 'key1', 'event' => 'bfforms.submit.replay']],
        ['info', ['provider' => 'cf7', 'form' => '556', 'key' => 'key1', 'event' => 'bfforms.submit', 'status' => 'sent', 'spam' => false]],
    ]);
});
