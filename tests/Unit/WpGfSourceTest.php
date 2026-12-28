<?php

declare(strict_types=1);

use Bfforms\WordPress\Gf\WpGfSource;

require_once __DIR__ . '/../Support/GfApiFake.php';

/*
 * GFAPI::submit_form() merges its input into $_POST, so whatever a visitor posted next to the form's
 * fields would reach Gravity Forms: `gform_save=1` alone makes it skip every validation.
 */

beforeEach(function () {
    $this->post = $_POST;
    $this->files = $_FILES;
    GFAPI::$seen = [];
    GFAPI::$throw = false;
});

afterEach(function () {
    $_POST = $this->post;
    $_FILES = $this->files;
});

it('hands Gravity Forms the form fields only, never the raw request', function () {
    $_POST = ['gform_save' => '1', 'input_3' => 'ok@site.test', 'input_9' => 'forged', 'f' => ['3' => 'victim@site.test']];

    (new WpGfSource())->submit('1', ['input_3' => 'victim@site.test']);

    expect(GFAPI::$seen['post'])->toBe(['input_3' => 'victim@site.test']);
});

it('keeps backslashes and quotes, which Gravity Forms unslashes', function () {
    (new WpGfSource())->submit('1', ['input_1' => 'C:\\temp "x"', 'input_2' => ['a\\b']]);

    expect(GFAPI::$seen['read'])->toBe(['input_1' => 'C:\\temp "x"', 'input_2' => ['a\\b']]);
});

it('restores the request afterwards, also when Gravity Forms throws', function (bool $throw) {
    $_POST = ['gform_save' => '1'];
    $_FILES = ['other' => ['name' => 'a.txt']];
    GFAPI::$throw = $throw;

    try {
        (new WpGfSource())->submit('1', ['input_1' => 'x'], ['input_4' => ['name' => 'b.pdf']]);
    } catch (RuntimeException) {
    }

    expect(GFAPI::$seen['files'])->toBe(['input_4' => ['name' => 'b.pdf']])
        ->and($_POST)->toBe(['gform_save' => '1'])
        ->and($_FILES)->toBe(['other' => ['name' => 'a.txt']]);
})->with([false, true]);
