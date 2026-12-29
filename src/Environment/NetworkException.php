<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

\defined('ABSPATH') || exit;

/**
 * The HTTP API of WordPress could not send a request.
 */
final class NetworkException extends RuntimeException implements NetworkExceptionInterface
{
    public function __construct(private readonly RequestInterface $request, string $message)
    {
        parent::__construct($message);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
