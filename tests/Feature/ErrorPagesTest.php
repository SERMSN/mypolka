<?php

test('the error pages render localized messages and a home action', function () {
    foreach ([404, 500, 503] as $code) {
        $html = view('errors.'.$code)->render();

        expect($html)
            ->toContain(__('mypolka.errors.'.$code.'.title'))
            ->toContain(__('mypolka.errors.'.$code.'.message'))
            ->toContain(__('mypolka.errors.back_home'))
            ->toContain('myPolka');
    }
});

test('a missing page renders the branded 404 view with a 404 status', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee(__('mypolka.errors.404.title'))
        ->assertSee(__('mypolka.errors.back_home'));
});
