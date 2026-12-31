<?php

namespace Pecee\Controllers;

use Psr\Http\Message\ServerRequestInterface;

interface IResourceController
{

    /**
     * @return mixed
     */
    public function index(ServerRequestInterface $request);

    /**
     * @param mixed $id
     * @return mixed
     */
    public function show(ServerRequestInterface $request, $id);

    /**
     * @return mixed
     */
    public function store(ServerRequestInterface $request);

    /**
     * @return mixed
     */
    public function create(ServerRequestInterface $request);

    /**
     * View
     * @param mixed $id
     * @return mixed
     */
    public function edit(ServerRequestInterface $request, $id);

    /**
     * @param mixed $id
     * @return mixed
     */
    public function update(ServerRequestInterface $request, $id);

    /**
     * @param mixed $id
     * @return mixed
     */
    public function destroy(ServerRequestInterface $request, $id);

}