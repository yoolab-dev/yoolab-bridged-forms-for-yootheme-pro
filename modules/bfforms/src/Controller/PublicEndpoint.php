<?php

declare(strict_types=1);

namespace Bfforms\Controller;

use Bfforms\I18n;
use Bfforms\Log;
use Bfforms\Submit\SubmitResult;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * The two routes anyone can call. Whatever breaks behind them, even while the controller is being
 * built, the visitor gets a plain answer and learns that nothing was sent; Joomla would otherwise
 * print the exception's text on its error page.
 */
final class PublicEndpoint
{
    /** @param \Closure(): SubmitController $controller built inside the guard */
    public function __construct(private readonly \Closure $controller) {}

    public function submit(Request $request, Response $response): Response
    {
        try {
            $body = $request->getParsedBody();
            I18n::usePage(is_array($body) ? $body['_bf_lang'] ?? null : null);

            return ($this->controller)()->submit($request, $response);
        } catch (\Throwable $e) {
            self::log('bfforms.submit.failed', $e);

            return SubmitController::answer($request, $response, SubmitResult::error(I18n::t('The form could not be sent. Please try again later.')), 500);
        }
    }

    public function stamp(Request $request, Response $response): Response
    {
        try {
            return ($this->controller)()->stamp($request, $response);
        } catch (\Throwable $e) {
            self::log('bfforms.stamp.failed', $e);

            return $response->withHeader('Cache-Control', 'no-store, private')->withJson(['error' => 'Not available.'], 500);
        }
    }

    /** Class, code and throw site only: a message may quote submitted values. */
    private static function log(string $event, \Throwable $e): void
    {
        Log::write('error', ['event' => $event] + Log::fault($e));
    }
}
