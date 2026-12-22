<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // One nonce per request: the CSP allows only scripts carrying it
        // (plus same-origin files), so inline scripts need no
        // 'unsafe-inline'. Vite attaches it to the @vite tags and the
        // Blade theme snippet reads it via Vite::cspNonce().
        $nonce = base64_encode(random_bytes(18));
        $request->attributes->set('csp_nonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $connect = "connect-src 'self'";
        // No 'unsafe-inline': inline scripts must carry the per-request nonce.
        // Inline style attributes are still used by components, so styles
        // keep 'unsafe-inline'.
        $script = "script-src 'self' 'nonce-{$nonce}'";
        $style = "style-src 'self' 'unsafe-inline'";
        $img = "img-src 'self' data: blob:";
        $worker = "worker-src 'self'";

        if (app()->environment('local')) {
            $devOrigins = ' http://localhost:* http://127.0.0.1:*';
            $connect .= ' ws://localhost:* ws://127.0.0.1:*'.$devOrigins;
            $script .= $devOrigins;
            $style .= $devOrigins;
        }

        // The map page renders MapLibre with the public demo style; its
        // style/tiles are fetched (connect-src), sprites are images
        // (img-src) and MapLibre runs its worker from a blob (worker-src).
        $mapOrigin = ' https://demotiles.maplibre.org';
        $connect .= $mapOrigin;
        $img .= $mapOrigin;
        $worker .= ' blob:';

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            $img,
            "font-src 'self' data:",
            $worker,
            $style,
            $script,
            $connect,
        ]);
    }
}
