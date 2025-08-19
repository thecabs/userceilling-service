<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResourceTag
{
    /**
     * Usage: ->middleware('resource.tag:FINANCIAL,PII')
     */
    public function handle(Request $request, Closure $next, string $tagsCsv): Response
    {
        $existing = (array) $request->attributes->get('resource_tags', []);
        $tags     = array_values(array_unique(array_filter(array_map(
            fn ($t) => strtoupper(trim($t)),
            explode(',', $tagsCsv)
        ))));

        $request->attributes->set('resource_tags', array_values(array_unique(array_merge($existing, $tags))));

        return $next($request);
    }
}
