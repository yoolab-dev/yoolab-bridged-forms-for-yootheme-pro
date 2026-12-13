<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriter;
use Bfforms\Builder\NoDefinitionStore;
use Bfforms\Builder\NoFormWriter;
use Bfforms\Catalog\FormCatalog;
use Bfforms\Controller\AdminController;
use Bfforms\Controller\SubmitController;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Forward\NoForwardTrust;
use Bfforms\Listener\LoadCustomizerScript;
use Bfforms\Submit\FormRenderer;
use Bfforms\Submit\NoRateLimit;
use Bfforms\Submit\RateLimiter;
use Bfforms\Forward\TrustedProxies;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use YOOtheme\Builder;
use YOOtheme\Config;
use YOOtheme\Metadata;

defined('ABSPATH') || defined('_JEXEC') || exit();

return [
    'routes' => [
        // Builder only: default attributes = CSRF header + edit capability required.
        ['post', '/bfforms/forms', AdminController::class . '@forms'],
        ['post', '/bfforms/schema', AdminController::class . '@schema'],
        // Public: visitors submit here. Trust comes from the signed binding, not a session.
        ['post', '/bfforms/submit', SubmitController::class . '@submit', ['csrf' => false, 'allowed' => true]],
        // Fresh render stamp for pages served from a cache (bfforms.js derives it from the action).
        ['get', '/bfforms/stamp', SubmitController::class . '@stamp', ['csrf' => false, 'allowed' => true]],
    ],

    'events' => [
        'customizer.init' => [LoadCustomizerScript::class => '@handle'],
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            // Builder-first elements write into a form plugin: registered only where a FormWriter
            // exists (Gravity Forms on WordPress). Elsewhere (Joomla today) saving them could only
            // fail, so the picker offers the 0.1.0 Bridged Form alone.
            $builderFirst = ['bfforms_canvas', 'bfforms_input', 'bfforms_native', 'bfforms_pagebreak', 'bfforms_form_ref'];
            $hasWriter = \YOOtheme\app(FormWriter::class)->provider() !== '';
            foreach (glob(__DIR__ . '/elements/*/element.php') ?: [] as $file) {
                if ($hasWriter || !in_array(basename(dirname($file)), $builderFirst, true)) {
                    $builder->addTypePath($file);
                }
            }
        },
    ],

    'services' => [
        // CMS modules (bfforms-wordpress, bfforms-joomla) extend these with their adapters/storage.
        AdapterRegistry::class => fn(): AdapterRegistry => new AdapterRegistry(),
        RateLimiter::class => fn(): RateLimiter => new NoRateLimit(),
        ForwardTrust::class => fn(): ForwardTrust => new NoForwardTrust(),
        // Builder-first forms (PoC): the CMS module binds the writer of a supported form plugin.
        FormWriter::class => fn(): FormWriter => new NoFormWriter(),
        DefinitionStore::class => fn(): DefinitionStore => new NoDefinitionStore(),

        Signer::class => fn(Config $config): Signer => new Signer((string) $config('app.secret')),
        FormCatalog::class => fn(AdapterRegistry $registry): FormCatalog => new FormCatalog($registry),
        FormRenderer::class => fn(AdapterRegistry $registry, Signer $signer): FormRenderer => new FormRenderer($registry, $signer),
        SubmitHandler::class => fn(AdapterRegistry $registry, Signer $signer, RateLimiter $limiter): SubmitHandler => new SubmitHandler($registry, $signer, $limiter, Log::write(...)),

        AdminController::class => fn(FormCatalog $catalog): AdminController => new AdminController($catalog),
        SubmitController::class => fn(SubmitHandler $handler, ForwardTrust $trust, Signer $signer, RateLimiter $limiter): SubmitController => new SubmitController($handler, $trust, Log::write(...), $signer, TrustedProxies::fromEnvironment(), $limiter),
        LoadCustomizerScript::class => fn(Metadata $metadata): LoadCustomizerScript => new LoadCustomizerScript($metadata),
    ],
];
