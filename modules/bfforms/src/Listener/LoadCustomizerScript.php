<?php

declare(strict_types=1);

namespace Bfforms\Listener;

use Bfforms\Assets;
use Bfforms\Guard;
use YOOtheme\Metadata;

/** Adds the builder field component ("bfforms-source") to the customizer page. */
final class LoadCustomizerScript
{
    public function __construct(private readonly Metadata $metadata) {}

    public function handle(): void
    {
        // The customizer edits the whole site: it must open without our field.
        Guard::run('customizer', fn() => $this->metadata->set('script:bfforms-customizer', Assets::module('../../assets/js/customizer.js', __DIR__)));
    }
}
