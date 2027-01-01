<?php

declare(strict_types=1);

namespace Bfforms\Controller;

use Bfforms\Value;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\UnknownProvider;
use Bfforms\Catalog\FormCatalog;
use Bfforms\I18n;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Builder-only endpoints. Routes keep YOOtheme's defaults: the CSRF token header is required
 * and, on WordPress, the user needs the `edit_theme_options` capability.
 */
final class AdminController
{
    public function __construct(private readonly FormCatalog $catalog) {}

    public function forms(Request $request, Response $response): Response
    {
        return $response->withJson(['providers' => $this->catalog->providers()]);
    }

    public function schema(Request $request, Response $response): Response
    {
        $provider = Value::text($request->getParam('provider', ''));
        $formId = Value::text($request->getParam('form', ''));

        try {
            return $response->withJson($this->catalog->schema($provider, $formId));
        } catch (UnknownProvider|FormNotFound $e) {
            return $response->withStatus(404)->withJson(['message' => I18n::message($e->getMessage())]);
        }
    }
}
