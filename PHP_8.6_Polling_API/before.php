<?php
// BEFORE (A): run the six encodes one after another.
// It works, but there is no live progress and the total is the sum of all jobs.
// Usage: php before.php [input.mp4]

$src  = $argv[1] ?? __DIR__ . '/input.mp4';
$jobs = require __DIR__ . '/jobs.php';
@mkdir(__DIR__ . '/out');

$t0 = hrtime(true);
foreach ($jobs as $out => $args) {
    echo str_pad($out, 12), " encoding…";
    $proc = proc_open(
        ['ffmpeg', '-y', '-i', $src, ...$args, '-threads', '2', __DIR__ . "/out/$out"],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes);
    $code = proc_close($proc);                       // blocks until this job is done
    printf("\r%-12s %s done at %5.1fs\n", $out, $code === 0 ? '✅' : '❌', (hrtime(true) - $t0) / 1e9);
}
printf("\nTotal: %.1fs\n", (hrtime(true) - $t0) / 1e9);
