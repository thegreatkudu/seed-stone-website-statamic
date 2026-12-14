<?php

test('sign in and sign up go to the HMX Tech system', function (string $uri, string $target) {
    $this->get($uri)
        ->assertMovedPermanently()
        ->assertRedirect('https://software.hmxtech.co.tz'.$target);
})->with([
    'sign in' => ['/sign-in', '/login'],
    'sign up' => ['/sign-up', '/register'],
]);

test('old Truss Analyzer links go to the truss tool in the system', function (string $uri) {
    $this->get($uri)
        ->assertMovedPermanently()
        ->assertRedirect('https://software.hmxtech.co.tz/tools/truss');
})->with(['/truss', '/truss/', '/truss/app.html', '/truss/README.txt']);
