<?php

declare(strict_types=1);

namespace Bfforms\Listener;

use YOOtheme\Metadata;
use YOOtheme\Path;

/** Adds the builder field component ("bfforms-source") to the customizer page. */
final class LoadCustomizerScript
{
    public function __construct(private readonly Metadata $metadata) {}

    public function handle(): void
    {
        $this->metadata->set('script:bfforms-customizer', [
            'src' => Path::get('../../assets/js/customizer.js', __DIR__),
            'type' => 'module',
        ]);
    }
}
