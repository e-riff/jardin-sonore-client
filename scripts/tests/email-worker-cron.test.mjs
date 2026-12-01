import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const script = fileURLToPath(new URL('../check-email-worker-cron.sh', import.meta.url));
const backendPath = '/srv/jardin-sonore-backend';
const worker = (transport, lock, checkout = backendPath) => `* * * * * flock -n /tmp/${lock}.lock sh -lc 'cd ${checkout} && php bin/console messenger:consume ${transport} --env=prod --time-limit=240' >> /tmp/worker.log 2>&1`;
const pdf = worker('async', 'pdf');
const emails = worker('emails', 'emails');

for (const [name, cron, expected] of [
  ['separate workers and locks', `${pdf}\n${emails}\n`, 0],
  ['no worker', '', 1],
  ['legacy worker only', `${pdf}\n`, 1],
  ['commented email worker', `${pdf}\n# ${emails}\n`, 1],
  ['shared lock', `${pdf}\n${worker('emails', 'pdf')}\n`, 1],
  ['one worker for both queues', `${pdf}\n${worker('emails async', 'emails')}\n`, 1],
  ['PDF worker consumes emails too', `${worker('async emails', 'pdf')}\n${emails}\n`, 1],
  ['second queue after options', `${pdf}\n${worker('emails --memory-limit=256M async', 'emails')}\n`, 1],
  ['consume all after queue name', `${pdf}\n${worker('emails --all', 'emails')}\n`, 1],
  ['consume all still active', `${pdf}\n${emails}\n${worker('--all', 'all')}\n`, 1],
  ['missing PDF worker', `${emails}\n`, 1],
  ['email worker belongs to another checkout', `${pdf}\n${worker('emails', 'other', '/srv/another-app')}\n`, 1],
  ['similarly named checkout', `${pdf}\n${worker('emails', 'other', `${backendPath}-old`)}\n`, 1],
]) {
  test(name, () => {
    const result = spawnSync('bash', [script, backendPath], { input: cron, encoding: 'utf8' });
    assert.equal(result.error, undefined);
    assert.equal(result.status, expected, result.stderr);
  });
}
