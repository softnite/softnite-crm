<?php

namespace App\Http\Middleware;

use App\Services\Agents\AgentPresence;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every agent request marks the agent as "seen now" (attendance for today). */
class TrackAgentPresence
{
    public function __construct(private AgentPresence $presence) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAgent()) {
            $this->presence->seen($request->user());
        }

        return $next($request);
    }
}
