<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriters;
use Bfforms\Builder\NoDefinitionStore;
use Bfforms\Catalog\FormCatalog;
use Bfforms\Controller\AdminController;
use Bfforms\Controller\PublicEndpoint;
use Bfforms\Controller\SubmitController;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Forward\NoForwardTrust;
use Bfforms\Listener\LoadCustomizerScript;
use Bfforms\Listener\LoadTranslations;
use Bfforms\Submit\FormRenderer;
use Bfforms\Submit\NoRateLimit;
use Bfforms\Submit\RateLimiter;
use Bfforms\Forward\TrustedProxies;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use YOOtheme\Builder;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Translator;

defined('ABSPATH') || defined('_JEXEC') || exit();

return [
    'routes' => [
        // Builder only: default attributes = CSRF header + edit capability required.
        ['post', '/bfforms/forms', AdminController::class . '@forms'],
        ['post', '/bfforms/schema', AdminController::class . '@schema'],
        // Public: visitors submit here. Trust comes from the signed binding, not a session.
        ['post', '/bfforms/submit', PublicEndpoint::class . '@submit', ['csrf' => false, 'allowed' => true]],
        // Fresh render stamp for pages served from a cache (bfforms.js derives it from the action).
        ['get', '/bfforms/stamp', PublicEndpoint::class . '@stamp', ['csrf' => false, 'allowed' => true]],
    ],

    'events' => [
        'customizer.init' => [LoadCustomizerScript::class => '@handle', LoadTranslations::class => '@handle'],
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            // This runs on every page the builder renders: without our elements it still shows the rest.
            Guard::run('elements', static function () use ($builder): void {
                // Builder-first elements write into a form plugin: registered only where the CMS module
                // binds a FormWriter. Elsewhere saving them could only fail.
                $builderFirst = ['bfforms_canvas', 'bfforms_input', 'bfforms_native', 'bfforms_pagebreak', 'bfforms_form_ref'];
                $hasWriter = \YOOtheme\app(FormWriters::class)->any();
                foreach (glob(__DIR__ . '/elements/*/element.php') ?: [] as $file) {
                    if ($hasWriter || !in_array(basename(dirname($file)), $builderFirst, true)) {
                        $builder->addTypePath($file);
                    }
                }
            });
        },
    ],

    'services' => [
        // CMS modules (bfforms-wordpress, bfforms-joomla) extend these with their adapters/storage.
        AdapterRegistry::class => fn(): AdapterRegistry => new AdapterRegistry(),
        RateLimiter::class => fn(): RateLimiter => new NoRateLimit(),
        ForwardTrust::class => fn(): ForwardTrust => new NoForwardTrust(),
        // Builder-first forms (PoC): the CMS module binds the writer of a supported form plugin.
        FormWriters::class => fn(): FormWriters => new FormWriters(),
        DefinitionStore::class => fn(): DefinitionStore => new NoDefinitionStore(),

        Signer::class => fn(Config $config): Signer => new Signer(Value::text($config('app.secret'))),
        FormCatalog::class => fn(AdapterRegistry $registry): FormCatalog => new FormCatalog($registry),
        FormRenderer::class => fn(AdapterRegistry $registry, Signer $signer): FormRenderer => new FormRenderer($registry, $signer),
        SubmitHandler::class => fn(AdapterRegistry $registry, Signer $signer, RateLimiter $limiter): SubmitHandler => new SubmitHandler($registry, $signer, $limiter, Log::write(...), Events::submitted(...)),

        AdminController::class => fn(FormCatalog $catalog): AdminController => new AdminController($catalog),
        SubmitController::class => fn(SubmitHandler $handler, ForwardTrust $trust, Signer $signer, RateLimiter $limiter): SubmitController => new SubmitController($handler, $trust, Log::write(...), $signer, TrustedProxies::fromEnvironment(), $limiter),
        PublicEndpoint::class => fn(): PublicEndpoint => new PublicEndpoint(static fn(): SubmitController => \YOOtheme\app(SubmitController::class)),
        LoadCustomizerScript::class => fn(Metadata $metadata): LoadCustomizerScript => new LoadCustomizerScript($metadata),
        LoadTranslations::class => fn(Translator $translator): LoadTranslations => new LoadTranslations($translator),
    ],
];
