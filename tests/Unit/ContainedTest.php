<?php

declare(strict_types=1);

use Bfforms\Builder\Contained;
use YOOtheme\Config;

require_once __DIR__ . '/../Support/YoothemeHttp.php';

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'bfforms');
    ini_set('error_log', $this->log);
    Config::$customizer = false;
});
afterEach(function () {
    unlink($this->log);
    Config::$customizer = false;
});

$broken = function (): void {
    echo '<form>half a form';
    ob_start();
    echo 'inner';
    throw new RuntimeException('field without a type');
};

it('returns what a template prints', function () {
    expect(Contained::html('render.x', function (): void {
        echo '<form></form>';
    }))->toBe('<form></form>')->and(file_get_contents($this->log))->toBe('');
});

it('prints nothing of a form that breaks half way, and leaves no output buffer open', function () use ($broken) {
    $level = ob_get_level();
    expect(Contained::html('render.x', $broken))->toBe('')
        ->and(ob_get_level())->toBe($level)
        ->and(file_get_contents($this->log))->toContain('render.x');
});

it('tells the person editing the page', function () use ($broken) {
    Config::$customizer = true;
    expect(Contained::html('render.x', $broken))->toContain('could not be shown')->not->toContain('field without');
});

it('gives the fallback for code that does not print', function () {
    expect(Contained::run('options', fn() => throw new LogicException('x'), ['none']))->toBe(['none']);
});
