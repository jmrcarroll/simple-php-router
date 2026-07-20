<?php
require_once __DIR__ . '/vendor/autoload.php';

use Pecee\SimpleRouter\Route\RouteGroup;
use Pecee\SimpleRouter\SimpleRouter;

SimpleRouter::get('/', function () {
    return 'Hello World as string';
})->name('index');

SimpleRouter::get('/test', function () {
    return new \GuzzleHttp\Psr7\Response(200, [], 'Hello World from response');


})->name('test');

SimpleRouter::post('/test', function () {
    return 'Test POST';
})->name('test.post');

SimpleRouter::group(['prefix' => '/api', 'as' => 'api'], function () {

    SimpleRouter::group(['prefix' => '/v1', 'as' => 'v1'], function () {
        SimpleRouter::group(['prefix' => '/users', 'as' => 'users'], function () {
            SimpleRouter::get('/', function () {
                return 'Users';
            })->name('index');
            SimpleRouter::get('/create', function () {
                return 'Users';
            })->name('create');
            SimpleRouter::post('/', function () {
                return 'Users';
            })->name('store');
            SimpleRouter::get('/{id}', function () {
                return 'Users';
            })->name('show');
            SimpleRouter::get('/{id}/edit', function () {
                return 'Users';
            })->name('edit');
            SimpleRouter::post('/{id}', function () {
                return 'Users';
            })->name('update');
            SimpleRouter::post('/{id}/delete', function () {
                return 'Users';
            })->name('destroy');
        });

        SimpleRouter::get('/products', function () {
            return 'Products';
        })->name('products');
    });

    SimpleRouter::get('/users', function () {
        return 'Users';
    })->name('users');

    SimpleRouter::get('/posts', function () {
        return 'Posts';
    })->name('posts');
});




$results = SimpleRouter::router()->start();

if($results instanceof \Psr\Http\Message\ResponseInterface) {
    http_response_code($results->getStatusCode());
    foreach ($results->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header(sprintf('%s: %s', $name, $value), false);
        }
    }
    echo $results->getBody();
} else {
    echo $results;
}


var_dump($results);

