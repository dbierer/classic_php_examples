<?php
// The six encodes used by every demo script: output file => ffmpeg arguments.
// Each job gets "-threads 2" added by the scripts so six jobs share the CPU fairly.
return [
    '1080p.mp4'   => ['-vf', 'scale=-2:1080', '-c:v', 'libx264', '-preset', 'medium', '-c:a', 'aac'],
    '720p.mp4'    => ['-vf', 'scale=-2:720',  '-c:v', 'libx264', '-preset', 'medium', '-c:a', 'aac'],
    '480p.mp4'    => ['-vf', 'scale=-2:480',  '-c:v', 'libx264', '-preset', 'fast',   '-c:a', 'aac'],
    'web.webm'    => ['-c:v', 'libvpx-vp9', '-b:v', '1M', '-deadline', 'realtime', '-cpu-used', '8', '-row-mt', '1', '-c:a', 'libopus'],
    'preview.gif' => ['-vf', 'fps=5,scale=320:-1', '-an'],
    'audio.mp3'   => ['-vn', '-c:a', 'libmp3lame', '-q:a', '2'],
];
