<?php
function render(array $state, int $t0): void {
    echo "\e[H\e[J";                             // cursor home, clear screen
    foreach ($state as $out => $job) {
        $pct    = $job->done !== null && $job->code === 0 ? 100 : $job->pct;
        $filled = (int) round($pct / 4);
        $status = $job->done === null ? sprintf('%3d%%', $pct)
                : ($job->code === 0 ? sprintf('✅ %5.1fs', $job->done) : '❌ failed');
        printf("%-12s [%s%s] %s\n", $out, str_repeat('█', $filled), str_repeat('░', 25 - $filled), $status);
    }
    printf("\nelapsed %5.1fs\n", (hrtime(true) - $t0) / 1e9);
}
