<?php

declare(strict_types=1);

namespace Bfforms\Controller;

use Bfforms\Forward\ClientAddress;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Forward\TrustedProxies;
use Bfforms\Submit\RateLimiter;
use Bfforms\Submit\Returned;
use Bfforms\Submit\Signer;
use Bfforms\Submit\SubmitHandler;
use Bfforms\Submit\SubmitInput;
use Bfforms\Submit\SubmitResult;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Public submit endpoint (`csrf: false, allowed: true`, like YOOtheme's newsletter route).
 * JSON for the script, 303 back to the page for browsers without JavaScript (spec §8.1).
 * The static-export Worker posts here too, with the forward secret (spec §10, forward mode).
 */
final class SubmitController
{
    /** @param \Closure(string, array<string, mixed>): void $log */
    public function __construct(
        private readonly SubmitHandler $handler,
        private readonly ForwardTrust $trust,
        private readonly \Closure $log,
        private readonly Signer $signer,
        private readonly ?TrustedProxies $proxies = null,
        private readonly ?RateLimiter $limiter = null,
    ) {}

    /**
     * A fresh render stamp for a form whose page came from a cache (bfforms.js asks when the
     * page is old). Public like the submit route: it hands out nothing a page load does not.
     */
    public function stamp(Request $request, Response $response): Response
    {
        $response = $response->withHeader('Cache-Control', 'no-store, private');
        $token = $request->getQueryParams()['b'] ?? null;
        $binding = is_string($token) ? $this->signer->verifyBinding($token) : null;

        return $binding !== null
            ? $response->withJson(['stamp' => $this->signer->signTime(time(), $binding)])
            : $response->withJson(['error' => 'Unknown form.'], 400);
    }

    public function submit(Request $request, Response $response): Response
    {
        $body = $request->getParsedBody();
        $server = $request->getServerParams();
        $remote = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        $client = ClientAddress::resolve(
            $remote,
            $request->getHeaderLine(ForwardTrust::HEADER),
            $request->getHeaderLine('X-Forwarded-For'),
            $this->trust,
            $this->proxies,
        );
        if ($client === null) {
            // A wrong secret is the Worker's misconfiguration (or a probe): refuse before any check.
            // Logged at most 10 times per 10 minutes, so a probe cannot flood the log.
            if ($this->limiter === null || $this->limiter->hit('log|forward.secret_rejected')) {
                ($this->log)('warning', ['event' => 'bfforms.forward.secret_rejected']);
            }

            return $response->withJson(SubmitResult::error('Forward secret rejected.')->toArray(), 401);
        }

        $replay = $client['forwarded'] && $request->getHeaderLine(ForwardTrust::REPLAY_HEADER) === '1';
        // Files: PHP's own `$_FILES['f']` (adapters hand the temporary files to the plugin, which
        // checks is_uploaded_file() and moves them itself).
        $files = is_array($_FILES['f'] ?? null) ? $_FILES['f'] : [];
        $result = $this->handler->handle(SubmitInput::fromPost(is_array($body) ? $body : [], $client['ip'], time(), $replay, $files, $client['forwarded']));

        return self::answer($request, $response, $result);
    }

    /** JSON for the script; for a browser without it, the way back to the page. */
    public static function answer(Request $request, Response $response, SubmitResult $result, ?int $status = null): Response
    {
        if (str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return $response->withJson($result->toArray(), $status ?? $result->httpStatus());
        }

        $body = $request->getParsedBody();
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

        return Returned::address(is_string($target) ? $target : '/', $result->status, $key);
    }
}
