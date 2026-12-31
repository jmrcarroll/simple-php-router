<?php
class ResourceController implements \Pecee\Controllers\IResourceController
{

    public function index(\Psr\Http\Message\ServerRequestInterface $request) : ?string
    {
        return 'index';
    }

    public function show(\Psr\Http\Message\ServerRequestInterface $request, $id) : ?string
    {
        return 'show ' . $id;
    }

    public function store(\Psr\Http\Message\ServerRequestInterface $request) : ?string
    {
        return 'store';
    }

    public function create(\Psr\Http\Message\ServerRequestInterface $request) : ?string
    {
        return 'create';
    }

    public function edit(\Psr\Http\Message\ServerRequestInterface $request, $id) : ?string
    {
        return 'edit ' . $id;
    }

    public function update(\Psr\Http\Message\ServerRequestInterface $request, $id) : ?string
    {
        return 'update ' . $id;
    }

    public function destroy(\Psr\Http\Message\ServerRequestInterface $request, $id) : ?string
    {
        return 'destroy ' . $id;
    }
}