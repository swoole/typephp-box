// Exercise the actual selftest script with simulated WebKit and WebView2 hosts.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const policy = "default-src 'self'; script-src 'unsafe-inline'";
const html = fs.readFileSync(__dirname + '/../ui/selftest.html', 'utf8');
const script = html.match(/<script>([\s\S]*?)<\/script>/)[1]
  .replace('"__EXPECTED_POLICY__"', JSON.stringify(policy))
  .replace('"__CHECK_ASSET__"', 'true');

async function check(platform, policies, expected, fail = '') {
  const messages = [];
  const host = {postMessage: message => messages.push(message)};
  let onReady;
  const window = {
    addEventListener(name, handler) {
      assert.equal(name, 'DOMContentLoaded');
      onReady = handler;
    },
    typephp: {
      on(name, listener) {
        assert.equal(name, 'async_job_done');
        this.notify = listener;
        return () => { this.notify = null; };
      },
      async invoke(command, payload) {
        if (command === fail) throw new Error('IPC rejected');
        if (command === 'system_settings') return {tray_enabled: true};
        if (command === 'async_job_start') {
          if (payload.kind === fail) throw new Error('rejected');
          if (this.notify && fail !== 'event') this.notify({job_id: payload.kind});
          return {job_id: payload.kind, state: 'running'};
        }
        if (command === 'async_job_cancel') return {state: 'canceled'};
        assert.equal(command, 'async_job_status');
        if (payload.job_id === 'runtimes') return {state: fail === 'blocked' ? 'done' : 'running'};
        return {state: 'done', result: {items: [{name: fail === 'fixture' ? 'wrong' : 'php-fixture'}]}};
      }
    }
  };
  if (platform === 'webkit') window.webkit = {messageHandlers: {typephp: host}};
  else window.chrome = {webview: host};
  const document = {
    querySelectorAll(selector) {
      assert.equal(selector, 'meta[http-equiv="Content-Security-Policy"]');
      return policies.map(content => ({content}));
    }
  };
  class Image {
    async decode() {
      assert.equal(this.src, 'typephp://asset/ui/assets/logo.png');
      if (fail === 'asset') throw new Error('image load failed');
    }
  }
  vm.runInNewContext(script, {window, document, Image, setTimeout: fn => fn()});
  await onReady();
  assert.deepEqual(messages, ['selftest:' + expected]);
}

(async () => {
  for (const platform of ['webkit', 'webview2']) {
    await check(platform, [policy], 'pass');
    await check(platform, [], 'fail');
    await check(platform, ['different'], 'fail');
    await check(platform, [policy, policy], 'fail');
    await check(platform, [policy], 'fail', 'php_list');
    await check(platform, [policy], 'fail', 'fixture');
    await check(platform, [policy], 'fail', 'event');
    await check(platform, [policy], 'fail', 'blocked');
    await check(platform, [policy], 'fail', 'asset');
  }
  console.log('WebView selftest script checks passed');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
