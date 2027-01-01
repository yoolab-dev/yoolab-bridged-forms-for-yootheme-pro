<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Builder\SyncedForm;
use Bfforms\Events;
use Bfforms\Joomla\ConvertForms\ConvertFormsAdapter;
use Bfforms\Schema\Field;
use Bfforms\Submit\Binding;
use Bfforms\Submit\NoRateLimit;
use Bfforms\Submit\Signer;
use Bfforms\Submit\Submission;
use Bfforms\Submit\SubmitHandler;
use Bfforms\Submit\SubmitInput;
use Bfforms\Submit\SubmitResult;
use Bfforms\WordPress\Cf7\Cf7Adapter;
use Bfforms\WordPress\Fluent\FluentAdapter;
use Bfforms\WordPress\Gf\GfAdapter;
use Bfforms\WordPress\Wpforms\WpformsAdapter;
use YOOtheme\Event;

require_once __DIR__ . '/../Support/YoothemeEvent.php';
require_once __DIR__ . '/../Support/Cf7Fakes.php';
require_once __DIR__ . '/../Support/GfFakes.php';
require_once __DIR__ . '/../Support/WpformsFakes.php';
require_once __DIR__ . '/../Support/ConvertFormsFakes.php';
require_once __DIR__ . '/../Support/FluentFakes.php';

beforeEach(function () {
    Event::$listeners = [];
    $this->got = new ArrayObject();
    Event::$listeners[Events::SUBMITTED] = [fn(Submission $s) => $this->got->append($s)];
    // Events logs through error_log(): keep it out of the test output, and readable.
    $this->logFile = (string) tempnam(sys_get_temp_dir(), 'bfforms');
    $this->errorLog = (string) ini_set('error_log', $this->logFile);
});

afterEach(function () {
    ini_set('error_log', $this->errorLog);
    unlink($this->logFile);
});

/** @param array<string, mixed> $values */
function submitTo(AdapterInterface $adapter, string $formId, array $values, array $overrides = [], bool $replay = false): SubmitResult
{
    $signer = new Signer('test-secret-0123456789abcdef');
    $binding = new Binding($adapter->id(), $formId, 'key1');
    $handler = new SubmitHandler((new AdapterRegistry())->add($adapter), $signer, new NoRateLimit(), null, Events::submitted(...));

    return $handler->handle(SubmitInput::fromPost($overrides + [
        '_bf_form' => $signer->signBinding($binding),
        '_bf_t' => $signer->signTime(1_800_000_000 - 10, $binding),
        '_bf_hp' => '',
        'f' => $values,
    ], '203.0.113.9', 1_800_000_000, $replay));
}

it('tells listeners about an accepted submission: form, fields, values, consent', function () {
    $result = submitTo(new Cf7Adapter(cf7source(['556' => contactForm()])), '556', ['your-email' => 'ada@example.com', 'consent' => '1', 'evil' => 'x']);
    $s = $this->got[0];

    expect($result->status)->toBe('sent')
        ->and($this->got)->toHaveCount(1)
        ->and([$s->provider, $s->formId, $s->formKey, $s->acceptedAt, $s->replay])->toBe(['cf7', '556', 'key1', 1_800_000_000, false])
        ->and($s->id)->toMatch('/^[0-9a-f]{32}$/')
        ->and($s->values['your-email'])->toBe('ada@example.com')
        ->and($s->values)->not->toHaveKey('evil')
        ->and(array_column(array_map(fn(Field $f) => $f->toArray(), $s->fields), 'type', 'id')['your-email'])->toBe('email')
        ->and($s->consented('consent'))->toBeTrue()
        ->and($s->consented('your-email'))->toBeFalse()
        ->and($s->consented('ghost'))->toBeFalse();
});

it('marks a replay from the static export queue', function () {
    submitTo(new Cf7Adapter(cf7source(['556' => contactForm()])), '556', [], replay: true);

    expect($this->got[0]->replay)->toBeTrue();
});

it('reports no consent when the box is not ticked, or when ticking it means refusing', function () {
    $form = ['title' => 'Opt', 'tags' => [
        cf7tag('acceptance', 'agree', ['optional'], [], 'Send me news'),
        cf7tag('acceptance', 'refuse', ['optional', 'invert'], [], 'Do not send me news'),
    ]];
    $adapter = new Cf7Adapter(cf7source(['1' => $form]));
    submitTo($adapter, '1', []);
    submitTo($adapter, '1', ['agree' => '1', 'refuse' => '1']);

    expect([$this->got[0]->consented('agree'), $this->got[0]->consented('refuse')])->toBe([false, false])
        ->and([$this->got[1]->consented('agree'), $this->got[1]->consented('refuse')])->toBe([true, false]);
});

it('stays silent when the plugin refuses, or our own checks do', function (array $result, array $overrides) {
    $source = cf7source(['556' => contactForm()]);
    $source->result = $result;
    submitTo(new Cf7Adapter($source), '556', [], $overrides);

    expect($this->got)->toHaveCount(0);
})->with([
    'invalid' => [['status' => 'validation_failed', 'message' => 'x'], []],
    'spam' => [['status' => 'spam', 'message' => 'x'], []],
    'mail failed' => [['status' => 'mail_failed', 'message' => 'x'], []],
    'honeypot (the visitor sees "sent")' => [['status' => 'mail_sent', 'message' => 'x'], ['_bf_hp' => 'http://spam']],
    'forged stamp' => [['status' => 'mail_sent', 'message' => 'x'], ['_bf_t' => 'forged.token']],
]);

it('fires for every form plugin, and not for what one files as spam', function (Closure $adapter, string $formId, bool $fires) {
    $result = submitTo($adapter(), $formId, []);

    // The visitor cannot tell: same status and body either way.
    expect($result->status)->toBe('sent')
        ->and($result->toArray())->toHaveKeys(['status', 'message', 'errors'])->not->toHaveKey('spam')
        ->and($this->got)->toHaveCount($fires ? 1 : 0);
})->with([
    'gravityforms' => [fn() => new GfAdapter(gfsource(['1' => gfForm()])), '1', true],
    'gravityforms spam' => [function () {
        $source = gfsource(['1' => gfForm()]);
        $source->result['is_spam'] = true;

        return new GfAdapter($source);
    }, '1', false],
    'wpforms' => [fn() => new WpformsAdapter(wpfsource(['1010' => wpfForm()])), '1010', true],
    'wpforms spam' => [function () {
        $source = wpfsource(['1010' => wpfForm()]);
        $source->result['spam'] = true;

        return new WpformsAdapter($source);
    }, '1010', false],
    'fluentform' => [fn() => new FluentAdapter(ffsource(['4' => ffForm()])), '4', true],
    'fluentform spam' => [function () {
        $source = ffsource(['4' => ffForm()]);
        $source->result['spam'] = true;

        return new FluentAdapter($source);
    }, '4', false],
    // Convert Forms refuses spam with an error; it files none as accepted.
    'convertforms' => [fn() => new ConvertFormsAdapter(cfsource(['1' => cfForm()])), '1', true],
]);

it('keeps the visitor\'s "sent" when an add-on fails, and logs no message text', function () {
    Event::$listeners[Events::SUBMITTED] = [fn() => throw new RuntimeException('API refused ada@example.com', 42)];
    $result = submitTo(new Cf7Adapter(cf7source(['556' => contactForm()])), '556', ['your-email' => 'ada@example.com']);
    $log = (string) file_get_contents($this->logFile);

    expect($result->toArray())->toBe(['status' => 'sent', 'message' => 'Thank you for your message. It has been sent.', 'errors' => []])
        ->and($log)->toContain('"event":"bfforms.listener_error"', '"listener_of":"bfforms.submitted"', '"form":"556"', '"code":42')
        ->and($log)->not->toContain('ada@example.com');
});

it('hands add-ons the settings of a Form element that was just synced, and survives their failure', function () {
    $form = new SyncedForm('gravityforms', '7', 'key1', ['title' => 'Contact', 'news_list' => '3']);
    $got = null;
    Event::$listeners[Events::SYNCED] = [function (SyncedForm $f) use (&$got) {
        $got = $f;

        throw new RuntimeException('nope');
    }];
    Events::synced($form);

    expect($got)->toBe($form)->and((string) file_get_contents($this->logFile))->toContain('"listener_of":"bfforms.synced"');
});
