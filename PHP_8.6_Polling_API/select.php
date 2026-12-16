<?php
// BEFORE (C): the pre-8.6 fix with stream_select(). It works, but note the boilerplate:
// the $read array is rebuilt on every loop, write/except must be passed by reference,
// and each ready stream has to be mapped back to its job by hand.
// Usage: php select.php [input.mp4]

require __DIR__ . '/render.php';
$src  = $argv[1] ?? __DIR__ . '/input.mp4';
$jobs = require __DIR__ . '/jobs.php';
@mkdir(__DIR__ . '/out');
$dur  = (float) shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($src));

$t0      = hrtime(true);
$state   = [];
$streams = [];                                   // id => stream
$owners  = [];                                   // id => [job, kind]   ← manual bookkeeping

foreach ($jobs as $out => $args) {
    $proc = proc_open(
        ['ffmpeg', '-y', '-i', $src, ...$args, '-threads', '2',
         '-progress', 'pipe:1', '-nostats', __DIR__ . "/out/$out"],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes);
    $state[$out] = (object)['proc' => $proc, 'pct' => 0.0, 'buf' => '', 'open' => 2, 'done' => null, 'code' => null];

    foreach ([1 => 'progress', 2 => 'log'] as $fd => $kind) {
        stream_set_blocking($pipes[$fd], false);
        $id            = get_resource_id($pipes[$fd]);
        $streams[$id]  = $pipes[$fd];
        $owners[$id]   = [$out, $kind];
    }
}

while ($streams) {
    $read   = array_values($streams);            // ← rebuilt on every single loop
    $write  = null;
    $except = null;
    if (stream_select($read, $write, $except, 0, 250_000) === false) {
        exit("stream_select failed\n");
    }
    foreach ($read as $pipe) {
        $id            = get_resource_id($pipe);
        [$out, $kind]  = $owners[$id];           // ← map the stream back to its job
        $job           = $state[$out];
        $data          = (string) fread($pipe, 65536);

        if ($kind === 'progress' && $data !== '') {
            $job->buf .= $data;
            if (preg_match_all('/^out_time_us=(\d+)$/m', $job->buf, $m)) {
                $job->pct = min(100, end($m[1]) / 1e6 / $dur * 100);
            }
            if (($nl = strrpos($job->buf, "\n")) !== false) {
                $job->buf = substr($job->buf, $nl + 1);
            }
        }

        if (feof($pipe)) {
            unset($streams[$id], $owners[$id]);  // ← and remember to clean up both maps
            fclose($pipe);
            if (--$job->open === 0) {
                $job->code = proc_close($job->proc);
                $job->done = (hrtime(true) - $t0) / 1e9;
            }
        }
    }
    render($state, $t0);
}
