<?php
declare(strict_types=1);

test('trip: classic tripcode matches the long-standing Futaba algorithm', function () {
    same(['Anon', '!ozOtJW9BFA', null], array_merge(Trip::parse('Anon#password', 's'), [null]));
});

test('trip: secure tripcode depends on the server secret', function () {
    [, $a] = Trip::parse('x##password', 'one');
    [, $b] = Trip::parse('x##password', 'two');
    same(true, str_starts_with($a, '!!'));
    same(false, $a === $b);
    lacks('password', $a);
});

test('trip: a typed exclamation mark cannot fake a tripcode', function () {
    same(['fakeozOtJW9BFA', ''], Trip::parse('fake!ozOtJW9BFA', 's'));
});

test('trip: no hash means no tripcode', function () {
    same(['Bob', ''], Trip::parse('  Bob ', 's'));
});
