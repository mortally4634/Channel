<?php
declare(strict_types=1);

test('media: a script disguised as an image is refused', function () {
    $app = site();
    $path = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($path, "<?php system('id'); ?>");
    refused('type', fn () => post($app, null, [], upload($path, 'x.jpg')));
});

test('media: SVG is refused', function () {
    $app = site();
    $path = tempnam(sys_get_temp_dir(), 'svg');
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');
    refused('type', fn () => post($app, null, [], upload($path, 'x.svg')));
});

test('media: extension comes from the content and thumbnails are made', function () {
    $app = site();
    [$t] = post($app, null, [], upload(image('jpeg', 800, 400), '../../evil.php'));
    $op = $app->boards->thread('t', $t)['posts'][0];
    same(['.jpg', 800, 400, 250, 125], [$op['ext'], $op['w'], $op['h'], $op['tn_w'], $op['tn_h']]);
    same(true, is_file($app->boards->filePath('t', $op)));
    same(true, is_file($app->boards->thumbPath('t', $op)));
    lacks('/', $op['filename']);
});

test('media: data appended to a PNG is dropped', function () {
    $app = site();
    $path = image('png');
    file_put_contents($path, '<?php echo 1;', FILE_APPEND);
    [$t] = post($app, null, [], upload($path));
    $op = $app->boards->thread('t', $t)['posts'][0];
    lacks('<?php', file_get_contents($app->boards->filePath('t', $op)));
});

test('media: oversized files are refused', function () {
    $app = site(['max_file' => 100]);
    refused('large', fn () => post($app, null, [], upload(image())));
});

test('media: huge dimensions are refused', function () {
    $app = site();
    $path = tempnam(sys_get_temp_dir(), 'big');
    // A PNG header that claims 30000 x 30000 pixels.
    $ihdr = pack('NNC5', 30000, 30000, 8, 2, 0, 0, 0);
    file_put_contents($path, "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr)) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND')));
    refused('dimensions', fn () => post($app, null, [], upload($path)));
});

test('media: video is accepted only where the board allows it, with a thumbnail', function () {
    if (!Media::hasFfmpeg()) {
        echo "skip  video test: FFmpeg is not installed
";
        return;
    }
    $path = tempnam(sys_get_temp_dir(), 'vid') . '.webm';
    exec('ffmpeg -v error -y -f lavfi -i testsrc=duration=1:size=320x240:rate=5 -metadata title=secretplace ' . escapeshellarg($path), result_code: $code);
    same(0, $code);
    refused('type', fn () => post(site(), null, [], upload($path, 'clip.webm')));
    $app = site(['video' => true]);
    [$t] = post($app, null, [], upload($path, 'clip.webm'));
    $op = $app->boards->thread('t', $t)['posts'][0];
    same(['.webm', 320, 240], [$op['ext'], $op['w'], $op['h']]);
    same(true, is_file($app->boards->thumbPath('t', $op)));
    lacks('secretplace', file_get_contents($app->boards->filePath('t', $op)));
});
