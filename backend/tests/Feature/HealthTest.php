<?php

it('reports healthy', function () {
    $this->get('/up')->assertOk();
});

it('responds with JSON at the root', function () {
    $this->getJson('/')->assertOk()->assertJsonStructure(['name', 'api']);
});
