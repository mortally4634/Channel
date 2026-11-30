<?php
declare(strict_types=1);

/**
 * Builds a tiny MaxMind-format database in which 1.0.0.0/8 is in $code and
 * everything else is unknown.
 */
function mmdb(string $code, int $recordSize = 24): string
{
    $string = fn (string $s) => chr(0x40 | strlen($s)) . $s;
    $map = fn (array $pairs) => chr(0xE0 | count($pairs)) . implode('', array_map(fn ($k, $v) => $string($k) . $v, array_keys($pairs), $pairs));
    $uint = fn (int $n) => chr(0xC1) . chr($n); // uint32 of one byte
    $nodes = 8;
    $found = $nodes + 16; // first byte of the data section
    $tree = '';
    foreach (str_split('00000001') as $i => $bit) {
        $next = $i === 7 ? $found : $i + 1;
        [$left, $right] = $bit === '0' ? [$next, $nodes] : [$nodes, $next];
        $tree .= match ($recordSize) {
            24 => substr(pack('N', $left), 1) . substr(pack('N', $right), 1),
            28 => substr(pack('N', $left), 1) . chr((($left >> 24) << 4) | ($right >> 24)) . substr(pack('N', $right), 1),
            32 => pack('NN', $left, $right),
        };
    }
    $data = $map(['country' => $map(['iso_code' => $string($code)])]);
    $meta = $map(['node_count' => $uint($nodes), 'record_size' => $uint($recordSize), 'ip_version' => $uint(4)]);
    $path = tempnam(sys_get_temp_dir(), 'mmdb');
    file_put_contents($path, $tree . str_repeat("\0", 16) . $data . "\xab\xcd\xefMaxMind.com" . $meta);
    return $path;
}

test('geo: looks up an address in a MaxMind-format database', function () {
    foreach ([24, 28, 32] as $size) {
        $geo = new Geo(mmdb('NZ', $size));
        same('NZ', $geo->lookup('1.2.3.4'));
        same('', $geo->lookup('2.2.3.4'));
        same('', $geo->lookup('not an address'));
        same('', $geo->lookup('2001:db8::1'));
    }
});

test('geo: a missing or damaged database means no country', function () {
    same('', (new Geo('/nonexistent'))->lookup('1.2.3.4'));
    same('', (new Geo(image()))->lookup('1.2.3.4'));
});

test('geo: only real country codes are accepted', function () {
    same('NZ', Geo::code('nz'));
    same('', Geo::code('XX'));
    same('', Geo::code('../..'));
    same('New Zealand', Geo::name('NZ'));
});

test('flags: stored only on boards that show them', function () {
    $app = site(['flags' => true]);
    [$t] = $app->posting->create('t', null, ['comment' => 'x'], upload(image()), '10.0.0.1', null, 'de');
    same('DE', $app->boards->thread('t', $t)['posts'][0]['country']);
    same('DE', Api::thread($app, 't', $t)['posts'][0]['country']);
    $off = site();
    [$t] = $off->posting->create('t', null, ['comment' => 'x'], upload(image()), '10.0.0.1', null, 'de');
    same('', $off->boards->thread('t', $t)['posts'][0]['country']);
});

test('flags: fall back to the database, and visitors cannot choose their own', function () {
    $app = site(['flags' => true]);
    $app = new App($app->db, ['geoip' => mmdb('NZ')] + $app->config);
    [$t] = post($app, null, ['country' => 'FR'], null, '1.1.1.1');
    same('NZ', $app->boards->thread('t', $t)['posts'][0]['country']);
});

test('db: upgrading an older database adds the new column', function () {
    $app = site();
    // Rebuild the table without the new column. (Old SQLite versions cannot drop columns.)
    post($app, null);
    $columns = array_diff(array_keys($app->db->one('SELECT * FROM posts')), ['country']);
    $app->db->run('CREATE TABLE posts_old AS SELECT ' . implode(', ', $columns) . ' FROM posts');
    $app->db->run('DROP TABLE posts');
    $app->db->run('ALTER TABLE posts_old RENAME TO posts');
    $app->db->install();
    post($app, null);
    same(['', ''], array_column($app->db->all('SELECT country FROM posts'), 'country'));
});
