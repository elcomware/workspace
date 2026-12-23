/** Production-only SSR process boundary: never forward the renderer's raw output. */
import { spawn } from 'node:child_process';
import { resolve } from 'node:path';

const entry = resolve('bootstrap/ssr/app.js');
const child = spawn(process.execPath, [entry], {
    cwd: process.cwd(),
    env: {
        NODE_ENV: 'production',
        TZ: 'UTC',
        LANG: 'C.UTF-8',
    },
    stdio: ['ignore', 'pipe', 'pipe'],
});

let diagnostics = 0;
let stopping = false;
let failedToStart = false;
function flushDiagnostics() {
    if (diagnostics > 0) {
        process.stderr.write(
            `SSR diagnostic output suppressed: ${diagnostics} chunks.\n`,
        );
        diagnostics = 0;
    }
}

// Drain normal console output without copying it into container logs.
child.stdout.resume();
child.stderr.on('data', () => {
    diagnostics++;
});
const timer = setInterval(flushDiagnostics, 60000);
timer.unref();

child.once('spawn', () => {
    process.stdout.write('SSR renderer process started.\n');
});
child.once('error', () => {
    failedToStart = true;
    process.stderr.write('SSR renderer start failed.\n');
});
child.once('close', (code) => {
    clearInterval(timer);
    flushDiagnostics();
    process.stdout.write('SSR renderer exited.\n');
    process.exitCode = failedToStart ? 1 : (code ?? (stopping ? 0 : 1));
});

for (const signal of ['SIGTERM', 'SIGINT']) {
    process.once(signal, () => {
        stopping = true;
        child.kill(signal);
    });
}
