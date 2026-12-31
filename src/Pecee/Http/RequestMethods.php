<?php

namespace Pecee\Http;

enum RequestMethods: string
{
    case GET = 'get';
    case POST = 'post';
    case PUT = 'put';
    case PATCH = 'patch';
    case OPTIONS = 'options';
    case DELETE = 'delete';
    case HEAD = 'head';
}
