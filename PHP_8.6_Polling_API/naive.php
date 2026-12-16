<?php
// BEFORE (B): naive parallel version. THIS SCRIPT HANGS ON PURPOSE.
// All six jobs start at once, then we read each job's stdout to the end before stderr.
// ffmpeg fills the stderr pipe buffer (64 KB on Linux), blocks writing to it,
// never finishes stdout, and PHP waits forever. Press Ctrl+C to stop it.
// Usage: php naive.php [input.mp4]

$src  = $argv[1] ?? __DIR__ . '/input.mp4';
$jobs = require __DIR__ . '/jobs.php';
@mkdir(__DIR__ . '/out');

$t0    = hrtime(true);
$procs = [];
foreach ($jobs as $out => $args) {
    $proc = proc_open(
        ['ffmpeg', '-y', '-loglevel', 'debug', '-i', $src, ...$args, '-threads', '2', '-progress', 'pipe:1', __DIR__ . "/out/$out"],
        [0 => ['file', '/dev/null', 'r'], 
         1 => ['pipe', 'w'], 
         2 => ['pipe', 'w']],
        $pipes);
    $procs[$out] = [$proc, $pipes];
}
echo "Started ", count($procs), " jobs. Reading results…\n";

// A ticking clock in a child process, so viewers can see that nothing is happening.
// (It must be a separate process: the parent is stuck inside a blocking read.)
$ticker = pcntl_fork();
if ($ticker === 0) {
    while (true) {
        printf("\r⏳ waiting… %5.1fs", (hrtime(true) - $t0) / 1e9);
        sleep(1);
    }
}

foreach ($procs as $out => [$proc, $pipes]) {
    $progress = stream_get_contents($pipes[1]);   // ← hangs: ffmpeg is stuck writing stderr
    $log      = stream_get_contents($pipes[2]);
    proc_close($proc);
    printf("\r%-12s done at %5.1fs\n", $out, (hrtime(true) - $t0) / 1e9);
}
posix_kill($ticker, SIGTERM);                    // never reached while the bug is in place
