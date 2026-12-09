import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const script = readFileSync(new URL('../../scripts/centro-wordpress-provision', import.meta.url), 'utf8');
const language = script.slice(script.indexOf('if ! wpcli language core install'), script.indexOf('state_write "$CREDENTIALS_FILE"'));

test('download uses stable universal core and Italian is activated after installation', () => {
    assert.match(script, /wpcli core download --locale=en_US --force/);
    assert.doesNotMatch(script, /core download --locale=it_IT/);
    assert.ok(script.indexOf('wpcli language core install') > script.indexOf('wpcli core install'));
    assert.match(language, /language core install it_IT --activate/);
});

for (const status of [0, 1]) {
    test(`language installation status ${status} is not silently ignored`, () => {
        const run = spawnSync('bash', ['-c', `set -euo pipefail
wpcli() { printf '%s\\n' "$*"; return ${status}; }
fail() { printf '%s\\n' "$1"; exit 1; }
progress() { printf 'PROGRESS %s\\n' "$*"; }
${language}`], { encoding: 'utf8' });
        assert.equal(run.status, status);
        if (status === 0) assert.match(run.stdout, /PROGRESS 38 language/);
        else {
            assert.match(run.stdout, /senza ricreare il database/);
            assert.doesNotMatch(run.stdout, /PROGRESS/);
        }
    });
}
