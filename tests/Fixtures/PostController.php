<?php

namespace Mcamara\Localization\Tests\Fixtures;

class PostController
{
    public function index() {}

    public function show(Page $post) {}

    public function update(Page $post) {}

    public function archive($year, $month = null) {}
}
