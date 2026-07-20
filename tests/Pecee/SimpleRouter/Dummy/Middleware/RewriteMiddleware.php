<?php

use Pecee\Http\Middleware\IMiddleware;
use Pecee\Http\Request;

class RewriteMiddleware implements IMiddleware {

    public function handle(Request $request)  : ?\Psr\Http\Message\ResponseInterface
    {

        $request->setRewriteCallback(function() {
            return 'ok';
        });
        return null;
    }

}