<?php

it('responds on /up for the container health check', function () {
    $this->get('/up')->assertOk();
});
