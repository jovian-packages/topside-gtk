<?php

pest()
    ->beforeEach(fn() => before())
    ->afterEach(fn() => after())
    ->in('Unit', 'Feature');

function before(): void
{
    echo "stfu";
}

function after(): void
{
    echo "bitch";
}