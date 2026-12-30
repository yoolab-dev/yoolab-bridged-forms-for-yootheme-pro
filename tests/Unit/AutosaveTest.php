<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\Events;
use Bfforms\WordPress\Cf7\Cf7FormWriter;
use YOOtheme\Event;
use YOOtheme\Services;

require_once __DIR__ . '/../Support/YoothemeHttp.php';
require_once __DIR__ . '/../Support/YoothemeEvent.php';
require_once __DIR__ . '/../Support/Cf7FormFake.php';

defined('ABSPATH') || define('ABSPATH', __DIR__);

beforeEach(function () {
    $this->cf7 = fakeCf7();
    $this->synced = new ArrayObject();
    Services::$set = [FormWriters::class => new FormWriters(new Cf7FormWriter($this->cf7))];
    Event::$listeners = [Events::SYNCED => [fn(object $form) => $this->synced->append($form)]];
    $this->field = cf7Input('email', ['label' => 'Your e-m']);
    $this->canvas = (object) ['type' => Canvas::TYPE, 'props' => ['title' => 'Contact'], 'children' => [Canvas::row($this->field)]];
    // The two transforms in YOOtheme's order: a field is loaded before its Form is saved.
    $this->save = function (array $params): void {
        $params += ['context' => 'save', 'path' => []];
        $transforms = static fn(string $type): array => (require __DIR__ . "/../../modules/bfforms/elements/{$type}/element.php")['transforms'];
        $transforms(Canvas::INPUT)['load']($this->field, $params);
        $transforms(Canvas::TYPE)['save']($this->canvas, $params);
    };
});
afterEach(function () {
    Services::$set = [];
    Event::$listeners = [];
});

it('writes nothing outside the page while the builder saves by itself', function () {
    $before = json_encode($this->canvas);

    ($this->save)(['autosave' => true]);

    expect($this->cf7->forms)->toBe([])
        ->and(json_encode($this->canvas))->toBe($before)
        ->and($this->synced)->toHaveCount(0);
});

it('leaves a form that exists as it is until the next real save', function () {
    ($this->save)([]);
    $form = $this->cf7->forms;
    $this->field->props['label'] = 'Your e-mail address';
    $before = json_encode($this->canvas);

    ($this->save)(['autosave' => true]);
    expect($this->cf7->forms)->toBe($form)
        ->and(json_encode($this->canvas))->toBe($before)
        ->and($this->synced)->toHaveCount(1);

    ($this->save)([]);
    expect($this->cf7->forms[1]['form'])->toContain('Your e-mail address')
        ->and($this->synced)->toHaveCount(2);
});

it('makes the form on a save without the param, or with another value in it', function (array $params) {
    ($this->save)($params);

    expect($this->cf7->forms)->toHaveCount(1)
        ->and($this->canvas->props['form_id'])->toBe('1')
        ->and($this->canvas->props['form_key'])->toMatch('/^[0-9a-f]{16}$/')
        ->and($this->field->name)->toBe('Your e-m')
        ->and($this->synced)->toHaveCount(1);
})->with(['absent' => [[]], 'false' => [['autosave' => false]], 'not a boolean' => [['autosave' => '1']]]);
