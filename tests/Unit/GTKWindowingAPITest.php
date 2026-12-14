<?php

use Jovian\UIToolkits\GTK\Windowing\GTKWindowingAPI;

it('returns true when checkInit is called.', function() {
    $api = new GTKWindowingAPI();

    expect($api->checkInit())->toBeTrue()
        ->and(gtk_is_initialized())->toBeTrue();
});
