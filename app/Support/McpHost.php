<?php

namespace App\Support;

/**
 * What the assistant calling the MCP server allows its apps to say.
 *
 * ChatGPT's app directory doesn't let an app sell or count digital goods:
 * no plans, credits, checkout or upgrade prompts, and no prices in tool
 * descriptions. A ChatGPT connection therefore gets the loop without the
 * billing half: no billing tools, no credit costs in schemas, and an
 * out-of-credits error that only says when reviews come back. Credits are
 * still spent and enforced on the server exactly as for every other host.
 *
 * The assistant is read from the OAuth app the token was issued to, by its
 * return address (AssistantCallback), never from a name a client sends.
 */
class McpHost
{
    /** Assistants whose directory rules keep billing out of the app. */
    public const NO_BILLING = ['ChatGPT'];

    public static function caller(): ?string
    {
        return AssistantCallback::forCaller(auth()->user());
    }

    public static function hidesBilling(): bool
    {
        return in_array(self::caller(), self::NO_BILLING, true);
    }
}
