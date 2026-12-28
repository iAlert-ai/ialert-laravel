<?php

declare(strict_types=1);

namespace IAlert\Laravel\Http;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lets a request through only when iAlert signed exactly this body, recently.
 */
final class VerifyWebhookSignature
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $timestamp = (string) $request->header('X-iAlert-Timestamp');
        $signature = (string) $request->header('X-iAlert-Signature');

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > (int) $this->config->get('ialert.webhook.tolerance', 300)) {
            throw new AccessDeniedHttpException('The webhook timestamp is missing or too old.');
        }

        $secrets = array_filter(array_map(trim(...), explode(',', (string) $this->config->get('ialert.webhook.secret'))));

        foreach ($secrets as $secret) {
            if (hash_equals('v1='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), $signature)) {
                return $next($request);
            }
        }

        throw new AccessDeniedHttpException('The webhook signature is not valid.');
    }
}
