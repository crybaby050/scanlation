<?php

namespace App\Services\Net;

class CurlTransport implements HttpTransport
{
    // Codes cURL liés à TLS.
    private const TLS_ERRORS = [35, 58, 59, 60, 77, 83, 90, 91];

    public function send(TransportRequest $request): HttpResponse
    {
        $this->checkCancelled($request);

        $target = $request->target;
        $status = 0;
        $headers = [];
        $headersDone = false;
        $body = '';
        $failure = null;

        $ip = str_contains($target->ip, ':') ? '['.$target->ip.']' : $target->ip;
        $handle = curl_init();

        curl_setopt_array($handle, [
            CURLOPT_URL => $target->url(),
            CURLOPT_RESOLVE => [$target->host.':'.$target->port.':'.$ip],
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $request->headers,
            CURLOPT_CONNECTTIMEOUT_MS => max(1, (int) ($request->connectTimeout * 1000)),
            CURLOPT_TIMEOUT_MS => max(1, (int) ($request->timeout * 1000)),
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use ($request, &$status, &$headers, &$headersDone, &$failure): int {
                $length = strlen($line);

                if ($headersDone) {
                    return $length;
                }

                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
                    $status = (int) $match[1];
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                } elseif (trim($line) === '' && $status >= 200) {
                    $headersDone = true;

                    // Redirection ou erreur : le corps est inutile.
                    if ($status >= 300) {
                        return 0;
                    }

                    $type = strtolower(trim(explode(';', $headers['content-type'] ?? '')[0]));

                    if ($request->allowedTypes !== [] && ! in_array($type, $request->allowedTypes, true)) {
                        $failure = new NetworkException(NetworkErrorKind::ContentType, 'Type de contenu non accepté.');

                        return 0;
                    }

                    if ((int) ($headers['content-length'] ?? 0) > $request->maxBytes) {
                        $failure = $this->tooLarge();

                        return 0;
                    }
                }

                return $length;
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use ($request, &$body, &$failure): int {
                if (strlen($body) + strlen($chunk) > $request->maxBytes) {
                    $failure = $this->tooLarge();

                    return 0;
                }

                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $result = $this->run($handle, $request);

        $connected = (string) curl_getinfo($handle, CURLINFO_PRIMARY_IP);

        if ($connected !== '' && inet_pton($connected) !== inet_pton($target->ip)) {
            throw new NetworkException(NetworkErrorKind::AddressNotPublic, 'Adresse non autorisée.');
        }

        if ($failure !== null) {
            throw $failure;
        }

        if ($headersDone && $status >= 300) {
            return new HttpResponse($status, $headers, '', $target->url());
        }

        if ($result !== CURLE_OK) {
            throw match (true) {
                $result === 28 => new NetworkException(NetworkErrorKind::Timeout, 'Le site met trop de temps à répondre.'),
                in_array($result, self::TLS_ERRORS, true) => new NetworkException(NetworkErrorKind::Tls, 'La connexion sécurisée au site a échoué.'),
                in_array($result, [5, 6, 7], true) => new NetworkException(NetworkErrorKind::Connection, 'Impossible de se connecter au site.'),
                default => new NetworkException(NetworkErrorKind::Network, 'La connexion au site a été interrompue.'),
            };
        }

        return new HttpResponse($status, $headers, $body, $target->url());
    }

    /** curl_multi permet d'interrompre une requête en cours. */
    private function run(\CurlHandle $handle, TransportRequest $request): int
    {
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);

        try {
            do {
                $state = curl_multi_exec($multi, $running);
                $this->checkCancelled($request);

                if ($running && curl_multi_select($multi, 0.2) === -1) {
                    usleep(10_000);
                }
            } while ($running && $state === CURLM_OK);

            $info = curl_multi_info_read($multi);

            return $info === false ? 56 : $info['result'];
        } finally {
            curl_multi_remove_handle($multi, $handle);
            curl_multi_close($multi);
        }
    }

    private function checkCancelled(TransportRequest $request): void
    {
        if ($request->isCancelled !== null && ($request->isCancelled)()) {
            throw new NetworkException(NetworkErrorKind::Cancelled, 'Import annulé.');
        }
    }

    private function tooLarge(): NetworkException
    {
        return new NetworkException(NetworkErrorKind::TooLarge, 'La réponse du site est trop volumineuse.');
    }
}