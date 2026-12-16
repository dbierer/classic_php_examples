<?php
// AFTER: PHP 8.6 Polling API. Six ffmpeg encodes, one PHP process, live progress, no deadlock.
// Usage: php after.php [input.mp4]

use Io\Poll\{Context, Event};
use Time\Duration;
require __DIR__ . '/render.php';
$src  = $argv[1] ?? __DIR__ . '/input.mp4';
$jobs = require __DIR__ . '/jobs.php';
@mkdir(__DIR__ . '/out');
$dur  = (float) shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($src));

$ctx   = new Context();                          // epoll / kqueue / … picked automatically
$state = [];
$t0    = hrtime(true);

foreach ($jobs as $out => $args) {
    $proc = proc_open(
        ['ffmpeg', '-y', '-i', $src, ...$args, '-threads', '2',
         '-progress', 'pipe:1', '-nostats', __DIR__ . "/out/$out"],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes);
    $state[$out] = (object)['proc' => $proc, 'pct' => 0.0, 'buf' => '', 'open' => 2, 'done' => null, 'code' => null];

    foreach ([1 => 'progress', 2 => 'log'] as $fd => $kind) {
        stream_set_blocking($pipes[$fd], false);
        $ctx->add(new StreamPollHandle($pipes[$fd]), [Event::Read], [$out, $kind]);
    }
}

$running = count($jobs);
while ($running > 0) {
    foreach ($ctx->wait(Duration::fromMilliseconds(250)) as $w) {
        [$out, $kind] = $w->getData();           // which job, which pipe: no lookup tables
        $job  = $state[$out];
        $pipe = $w->getHandle()->getStream();
        $data = (string) fread($pipe, 65536);    // ALWAYS drain, so ffmpeg never blocks

        if ($kind === 'progress' && $data !== '') {
            $job->buf .= $data;
            if (preg_match_all('/^out_time_us=(\d+)$/m', $job->buf, $m)) {
                $job->pct = min(100, end($m[1]) / 1e6 / $dur * 100);
            }
            if (($nl = strrpos($job->buf, "\n")) !== false) {
                $job->buf = substr($job->buf, $nl + 1);   // keep only the unfinished line
            }
        }

        if (feof($pipe)) {
            $w->remove();
            fclose($pipe);
            if (--$job->open === 0) {            // both pipes closed → job finished
                $job->code = proc_close($job->proc);
                $job->done = (hrtime(true) - $t0) / 1e9;
                $running--;
            }
        }
    }
    render($state, $t0);                         // redraw even on timeout, so the clock ticks
}
