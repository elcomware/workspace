import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { promisify } from 'node:util';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const run = promisify(execFile);
const supervisor = fileURLToPath(
    new URL('../../deploy/production/bin/ssr-supervisor.mjs', import.meta.url),
);

await test('production SSR supervisor discards raw child output and inherited secrets', async () => {
    const root = await mkdtemp(join(tmpdir(), 'workspace-ssr-log-'));
    try {
        await mkdir(join(root, 'bootstrap', 'ssr'), { recursive: true });
        await writeFile(
            join(root, 'bootstrap', 'ssr', 'app.js'),
            "console.log('synthetic-raw-public-path'); console.error('synthetic-private-diagnostic'); if (process.env.SYNTHETIC_SECRET !== undefined) process.exit(5);",
        );
        const result = await run(process.execPath, [supervisor], {
            cwd: root,
            env: { ...process.env, SYNTHETIC_SECRET: 'synthetic-credential' },
        });
        assert.match(result.stdout, /SSR renderer process started/);
        assert.match(result.stdout, /SSR renderer exited/);
        assert.match(result.stderr, /SSR diagnostic output suppressed/);
        for (const text of [
            'synthetic-raw-public-path',
            'synthetic-private-diagnostic',
            'synthetic-credential',
        ]) {
            assert.ok(!(result.stdout + result.stderr).includes(text));
        }
    } finally {
        await rm(root, { recursive: true, force: true });
    }
});
