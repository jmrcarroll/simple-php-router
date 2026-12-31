<?php

namespace Pecee\SimpleRouter;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

class ResponseEmitter
{
    public function emit(ResponseInterface $response): void
    {
        if (headers_sent($file, $line)) {
            throw new RuntimeException(sprintf('Cannot emit response; headers already sent in %s:%d.', $file, $line));
        }

        http_response_code($response->getStatusCode());

        foreach ($response->getHeaders() as $name => $values) {
            $replace = strtolower($name) !== 'set-cookie';
            foreach ($values as $value) {
                header($name . ': ' . $value, $replace);
                $replace = false;
            }
        }

        echo $response->getBody();
    }
}
