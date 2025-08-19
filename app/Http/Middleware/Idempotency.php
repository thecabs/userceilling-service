<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class Idempotency
{
    /**
     * Usage : ->middleware('idempotency:600')  // TTL secondes (optionnel)
     */
    public function handle(Request $request, Closure $next, ?int $ttl = null): Response
    {
        // Méthodes concernées
        if (!in_array($request->method(), ['POST','PUT','PATCH','DELETE'], true)) {
            return $next($request);
        }

        $headerName = config('http.idem.header', 'Idempotency-Key');
        $keyHeader  = $request->headers->get($headerName);

        if (!$keyHeader) {
            return response()->json([
                'error'   => 'Idempotency-Key header required',
                'header'  => $headerName,
            ], 400);
        }

        $ttl = $ttl ?? (int) config('http.idem.ttl', 600);
        $maxKb = (int) config('http.idem.max_body_kb', 64);

        $actor = (string) ($request->attributes->get('external_id') ?? $request->ip());
        $body  = $request->getContent();
        if (strlen($body) > ($maxKb * 1024)) {
            // On ne stocke pas de payloads trop gros
            return $next($request);
        }

        $fingerprint = sha1(implode('|', [
            $request->method(),
            $request->path(),
            $actor,
            $keyHeader,
            sha1($body),
        ]));

        $cacheKey = 'idem:'.$fingerprint;

        if (Cache::has($cacheKey)) {
            $stored = Cache::get($cacheKey);
            $resp = response($stored['body'], $stored['status']);
            foreach ($stored['headers'] as $h => $v) {
                $resp->headers->set($h, $v);
            }
            $resp->headers->set('X-Idempotent-Replay', '1');
            return $resp;
        }

        /** @var Response $response */
        $response = $next($request);

        // On ne stocke que les réponses "réplicables" (2xx ou 409)
        $status = $response->getStatusCode();
        if (($status >= 200 && $status < 300) || $status === 409) {
            // Safelist des headers à rejouer
            $headers = [];
            foreach (['Content-Type','Content-Language','Cache-Control','ETag','Last-Modified'] as $h) {
                if ($response->headers->has($h)) {
                    $headers[$h] = $response->headers->get($h);
                }
            }
            $payload = [
                'status'  => $status,
                'headers' => $headers,
                'body'    => (string) $response->getContent(),
            ];
            Cache::put($cacheKey, $payload, $ttl);
            $response->headers->set('X-Idempotent-Stored', '1');
        }

        return $response;
    }
}
