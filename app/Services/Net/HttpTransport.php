<?php

namespace App\Services\Net;

interface HttpTransport
{
    /**
     * Une seule requête, sans redirection ni réessai.
     *
     * @throws NetworkException
     */
    public function send(TransportRequest $request): HttpResponse;
}