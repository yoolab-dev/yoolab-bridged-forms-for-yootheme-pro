<?php

declare(strict_types=1);

namespace YOOtheme;

/** YOOtheme's own interface, as far as LoadTranslations uses it. */
interface Translator
{
    public function getLocale(): string;

    public function addResource(mixed $resource, ?string $locale = null): self;
}
