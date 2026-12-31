<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Mcp\Enums\MetaKey;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep answering assistants on the older MCP handshake the way we always have.
 *
 * MCP 2026-07-28 carries the protocol version in every call and gives errors
 * an HTTP status. Laravel MCP 1.x applies those statuses to everyone, but a
 * host still on `initialize` can read a 404 as "your session ended" and
 * reconnect, or give up on a 400 without reading the message inside. So for
 * those hosts:
 *
 * - a JSON-RPC error comes back as a 200, with the error in the body
 * - a version header we don't list is ignored rather than refused
 *
 * A host on 2026-07-28 gets the package's own answers untouched. Sign-in
 * (401) and rate limit (429) answers aren't JSON-RPC, so they keep their status.
 */
class AnswerOlderHosts
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->speaksPerCallVersions($request)) {
            return $next($request);
        }

        $request->headers->remove('MCP-Protocol-Version');

        $response = $next($request);

        if (in_array($response->getStatusCode(), [400, 404, 500], true) && $this->isRpcError($response)) {
            $response->setStatusCode(200);
        }

        return $response;
    }

    private function speaksPerCallVersions(Request $request): bool
    {
        $body = json_decode($request->getContent(), true);
        $meta = is_array($body) ? ($body['params']['_meta'] ?? null) : null;

        return is_array($meta)
            && (array_key_exists(MetaKey::PROTOCOL_VERSION->value, $meta)
                || array_key_exists(MetaKey::CLIENT_CAPABILITIES->value, $meta));
    }

    private function isRpcError(Response $response): bool
    {
        $body = json_decode((string) $response->getContent(), true);

        return is_array($body) && ($body['jsonrpc'] ?? null) === '2.0' && isset($body['error']['code']);
    }
}
