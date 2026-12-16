<?php

use astroselling\Jupiter\Products;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

function jupiterProducts(ArrayObject $history, Response ...$responses): Products
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $products = new Products('https://nova.test/jupiter/v1/', 'secret-token');
    $client = new ReflectionProperty($products, 'client');
    $client->setValue($products, new Client(['handler' => $stack] + $client->getValue($products)->getConfig()));

    return $products;
}

function jupiterProduct(string $idInErp): stdClass
{
    $product = new stdClass();
    $product->id_in_erp = $idInErp;

    return $product;
}

test('every request sends the token as a bearer header and never in the url', function (Closure $call, string $method, string $uri) {
    $history = new ArrayObject();
    $products = jupiterProducts($history, new Response(200, [], '{"data":[],"meta_data":{"total":0}}'));

    $call($products);

    $request = $history[0]['request'];
    expect($history)->toHaveCount(1)
        ->and($request->getMethod())->toBe($method)
        ->and((string) $request->getUri())->toBe('https://nova.test/jupiter/v1/' . $uri)
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer secret-token')
        ->and($request->getHeaderLine('Accept'))->toBe('application/json');
})->with([
    'getChannels' => [fn (Products $products) => $products->getChannels(), 'GET', 'channels'],
    'hasChannel' => [fn (Products $products) => $products->hasChannel('1'), 'GET', 'channels'],
    'getProducts' => [fn (Products $products) => $products->getProducts('1', 50), 'GET', 'channels/1/products?limit=50&offset=0'],
    'getProduct' => [fn (Products $products) => $products->getProduct('1', 'A-1'), 'GET', 'channels/1/products/A-1/'],
    'createProduct' => [fn (Products $products) => $products->createProduct('1', jupiterProduct('A-1')), 'POST', 'channels/1/products'],
    'updateProduct' => [fn (Products $products) => $products->updateProduct('1', jupiterProduct('A-1')), 'PUT', 'channels/1/products/A-1'],
    'deleteProduct' => [fn (Products $products) => $products->deleteProduct('A-1', '1'), 'DELETE', 'channels/1/products/A-1'],
]);

test('getProducts keeps the token out of the url on every page', function () {
    $history = new ArrayObject();
    $products = jupiterProducts(
        $history,
        new Response(200, [], '{"data":[{"id_in_erp":"A-1"}],"meta_data":{"total":2}}'),
        new Response(200, [], '{"data":[],"meta_data":{"total":2}}')
    );

    $result = $products->getProducts('1', 1);

    expect($result)->toHaveCount(1)
        ->and($history)->toHaveCount(2)
        ->and((string) $history[1]['request']->getUri())->toBe('https://nova.test/jupiter/v1/channels/1/products?limit=1&offset=1')
        ->and($history[1]['request']->getHeaderLine('Authorization'))->toBe('Bearer secret-token');
});

test('ids with url delimiters point to their own product', function (Closure $call, string $uri) {
    $history = new ArrayObject();
    $products = jupiterProducts($history, new Response(200, [], '{}'));

    $call($products);

    expect((string) $history[0]['request']->getUri())->toBe('https://nova.test/jupiter/v1/' . $uri);
})->with([
    'getProduct' => [fn (Products $products) => $products->getProduct('1', 'A#1?b'), 'channels/1/products/A%231%3Fb/'],
    'updateProduct' => [fn (Products $products) => $products->updateProduct('1', jupiterProduct('A#1?b')), 'channels/1/products/A%231%3Fb'],
    'deleteProduct' => [fn (Products $products) => $products->deleteProduct('A#1?b', '1'), 'channels/1/products/A%231%3Fb'],
]);
