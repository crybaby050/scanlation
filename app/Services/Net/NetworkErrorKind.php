<?php

namespace App\Services\Net;

enum NetworkErrorKind: string
{
    // Refus avant toute connexion (2E-1a).
    case InvalidUrl = 'invalid_url';
    case SchemeNotAllowed = 'scheme_not_allowed';
    case PortNotAllowed = 'port_not_allowed';
    case HostNotAllowed = 'host_not_allowed';
    case AddressNotPublic = 'address_not_public';
    case DnsFailure = 'dns_failure';

    // Pendant la connexion et la réponse (2E-1b).
    case Connection = 'connection';
    case Timeout = 'timeout';
    case Tls = 'tls';
    case Network = 'network';
    case TooLarge = 'too_large';
    case ContentType = 'content_type';
    case TooManyRedirects = 'too_many_redirects';
    case HttpStatus = 'http_status';
    case Cancelled = 'cancelled';
    case DeadlineExceeded = 'deadline_exceeded';
}