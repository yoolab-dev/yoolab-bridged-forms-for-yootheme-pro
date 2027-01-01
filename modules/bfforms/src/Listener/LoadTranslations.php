<?php

declare(strict_types=1);

namespace Bfforms\Listener;

use Bfforms\Guard;
use Bfforms\I18n;
use YOOtheme\Translator;

/** Adds our labels to YOOtheme's translator, so the customizer and the builder show them in the administrator's language. */
final class LoadTranslations
{
    public function __construct(private readonly Translator $translator) {}

    public function handle(): void
    {
        Guard::run('translations', function (): void {
            foreach (I18n::adminFiles($this->translator->getLocale()) as $file) {
                $this->translator->addResource($file);
            }
        });
    }
}
