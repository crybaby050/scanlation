<?php

namespace App\Services\Net;

use Closure;

/** Seul composant autorisé à faire des requêtes externes. */
class SafeHttpClient
{
    public function __construct(
        private UrlGuard $guard,
        private HttpTransport $transport,
        private Clock $clock,
    ) {
    }

    /**
     * @param  list<string>  $allowedHosts
     * @param  list<string>  $allowedTypes
     * @param  ?float  $deadline  horodatage absolu à ne pas dépasser
     *
     * @throws NetworkException
     */
    public function get(
        string $url,
        array $allowedHosts,
        int $maxBytes,
        array $allowedTypes = [],
        ?float $deadline = null,
        ?Closure $isCancelled = null,
        ?string $referer = null,
    ): HttpResponse {
        $maxAttempts = (int) config('scanlation.url_import.max_attempts');
        $delays = config('scanlation.url_import.retry_delays');
        $attempt = 0;

        while (true) {
            $this->checkState($deadline, $isCancelled, $attempt);
            $attempt++;

            try {
                $response = $this->follow($url, $allowedHosts, $maxBytes, $allowedTypes, $deadline, $isCancelled, $referer);

                return new HttpResponse($response->status, $response->headers, $response->body, $response->url, $attempt);
            } catch (NetworkException $e) {
                if ($attempt >= $maxAttempts || ! $this->isRetryable($e)) {
                    throw $e->withAttempts($attempt);
                }

                if ($e->retryAfterSeconds > config('scanlation.url_import.max_retry_after_seconds')) {
                    throw new NetworkException(
                        $e->kind,
                        'Le site demande d\'attendre avant un nouvel essai. Réessayez plus tard.',
                        $e->status,
                        $e->retryAfterSeconds,
                        $attempt,
                    );
                }

                $this->pause(max($delays[$attempt - 1] ?? end($delays), $e->retryAfterSeconds ?? 0), $deadline, $isCancelled, $attempt);
            }
        }
    }

    /** Une tentative : la requête et ses redirections, chacune revalidée. */
    private function follow(string $url, array $allowedHosts, int $maxBytes, array $allowedTypes, ?float $deadline, ?Closure $isCancelled, ?string $referer): HttpResponse
    {
        $settings = config('scanlation.url_import');
        $headers = ['User-Agent: '.$settings['user_agent']];

        if ($referer !== null && preg_match('/[\x00-\x20\x7F]/', $referer) !== 1) {
            $headers[] = 'Referer: '.$referer;
        }

        $previousScheme = null;

        for ($redirects = 0; ; $redirects++) {
            $this->checkState($deadline, $isCancelled, 1);
            $target = $this->guard->validate($url, $allowedHosts);

            if ($previousScheme === 'https' && $target->scheme === 'http') {
                throw new NetworkException(NetworkErrorKind::SchemeNotAllowed, 'Redirection non sécurisée refusée.');
            }

            $remaining = $deadline === null ? INF : $deadline - $this->clock->now();

            if ($remaining <= 0) {
                throw new NetworkException(NetworkErrorKind::DeadlineExceeded, 'Le temps prévu est écoulé.');
            }

            $response = $this->transport->send(new TransportRequest(
                $target,
                $headers,
                $maxBytes,
                $allowedTypes,
                min($settings['connect_timeout_seconds'], $remaining),
                min($settings['request_timeout_seconds'], $remaining),
                $isCancelled,
            ));

            if ($response->status >= 200 && $response->status < 300) {
                return $response;
            }

            $location = $response->headers['location'] ?? '';

            if (! in_array($response->status, [301, 302, 303, 307, 308], true) || $location === '') {
                throw $this->statusError($response);
            }

            if ($redirects >= $settings['max_redirects']) {
                throw new NetworkException(NetworkErrorKind::TooManyRedirects, 'Le site redirige trop de fois.');
            }

            $previousScheme = $target->scheme;
            $url = $this->absolute($location, $target);
        }
    }

    private function absolute(string $location, ValidatedTarget $from): string
    {
        if (preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $location)) {
            return $location;
        }

        if (str_starts_with($location, '//')) {
            return $from->scheme.':'.$location;
        }

        $origin = $from->scheme.'://'.$from->host;
        $path = explode('?', $from->pathAndQuery)[0];

        return match (true) {
            str_starts_with($location, '/') => $origin.$location,
            str_starts_with($location, '?') => $origin.$path.$location,
            default => $origin.substr($path, 0, strrpos($path, '/') + 1).$location,
        };
    }

    private function statusError(HttpResponse $response): NetworkException
    {
        $value = $response->headers['retry-after'] ?? '';
        $retryAfter = null;

        if (ctype_digit($value)) {
            $retryAfter = (int) $value;
        } elseif ($value !== '' && ($date = strtotime($value)) !== false) {
            $retryAfter = max(0, $date - (int) $this->clock->now());
        }

        $message = in_array($response->status, [403, 429], true)
            ? 'Le site refuse ou limite l\'accès. Utilisez l\'import manuel ou ZIP.'
            : 'Le site a renvoyé une erreur.';

        return new NetworkException(NetworkErrorKind::HttpStatus, $message, $response->status, $retryAfter);
    }

    private function isRetryable(NetworkException $e): bool
    {
        return match ($e->kind) {
            NetworkErrorKind::Connection,
            NetworkErrorKind::Timeout,
            NetworkErrorKind::Network,
            NetworkErrorKind::DnsFailure => true,
            NetworkErrorKind::HttpStatus => in_array($e->status, [408, 425, 429, 500, 502, 503, 504], true),
            default => false,
        };
    }

    private function pause(float $seconds, ?float $deadline, ?Closure $isCancelled, int $attempts): void
    {
        $end = $this->clock->now() + $seconds;

        // Inutile d'attendre si aucun essai ne peut suivre.
        if ($deadline !== null && $end >= $deadline) {
            throw new NetworkException(NetworkErrorKind::DeadlineExceeded, 'Le temps prévu est écoulé.', attempts: $attempts);
        }

        while ($this->clock->now() < $end) {
            $this->checkState($deadline, $isCancelled, $attempts);
            $this->clock->sleep(min(0.25, $end - $this->clock->now()));
        }
    }

    private function checkState(?float $deadline, ?Closure $isCancelled, int $attempts): void
    {
        if ($isCancelled !== null && $isCancelled()) {
            throw new NetworkException(NetworkErrorKind::Cancelled, 'Import annulé.', attempts: $attempts);
        }

        if ($deadline !== null && $this->clock->now() >= $deadline) {
            throw new NetworkException(NetworkErrorKind::DeadlineExceeded, 'Le temps prévu est écoulé.', attempts: $attempts);
        }
    }
}