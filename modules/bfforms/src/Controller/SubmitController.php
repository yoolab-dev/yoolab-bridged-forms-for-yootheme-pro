<?php

declare(strict_types=1);

namespace Bfforms\Controller;

use Bfforms\Submit\SubmitHandler;
use Bfforms\Submit\SubmitInput;
use Bfforms\Submit\SubmitResult;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Public submit endpoint (`csrf: false, allowed: true`, like YOOtheme's newsletter route).
 * JSON for the script, 303 back to the page for browsers without JavaScript (spec §8.1).
 */
final class SubmitController
{
    public function __construct(private readonly SubmitHandler $handler) {}

    public function submit(Request $request, Response $response): Response
    {
        $body = $request->getParsedBody();
        $server = $request->getServerParams();
        $ip = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';

        $result = $this->handler->handle(SubmitInput::fromPost(is_array($body) ? $body : [], $ip, time()));

        if (str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return $response->withJson($result->toArray(), $result->httpStatus());
        }

        $key = is_array($body) && is_string($body['_bf_key'] ?? null) ? $body['_bf_key'] : '';

        return $response->withRedirect(self::backTo($request, $result, $key), 303);
    }

    /** Same-origin Referer only, so the route cannot be used as an open redirect. */
    private static function backTo(Request $request, SubmitResult $result, string $key): string
    {
        $referer = $request->getHeaderLine('Referer');
        $host = $request->getUri()->getHost();
        $parts = parse_url($referer);
        $target = is_array($parts) && ($parts['host'] ?? null) === $host
            ? strtok($referer, '#')
            : '/';
        $target = is_string($target) ? $target : '/';
        $target = (string) preg_replace('/([?&])bf_(status|form)=[^&]*&?/', '$1', $target);
        $target = rtrim($target, '?&');
        $query = http_build_query(['bf_status' => $result->status, 'bf_form' => $key]);

        return $target . (str_contains($target, '?') ? '&' : '?') . $query . ($key !== '' ? '#bf-' . rawurlencode($key) : '');
    }
}
