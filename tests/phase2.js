// Run the application's own job and dialog code against a deferred IPC transport.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../ui/app.js', 'utf8');
const start = source.indexOf('  function invoke(');
const end = source.indexOf('  function payload()', start);
assert(start > 0 && end > start);
const requests = [];
const events = {};
const timers = new Map();
let seq = 0;
const window = {
  outerWidth: 1000, outerHeight: 720,
  addEventListener(key, callback) { events[key] = callback; },
  typephp: {
    invoke(cmd, args) {
      return new Promise((resolve, reject) => requests.push({cmd, args, resolve, reject}));
    },
    on(key, callback) {
      assert(!events[key], 'two consumers of ' + key);
      events[key] = callback;
      return () => { delete events[key]; };
    }
  }
};
const ctx = vm.createContext({
  window, t: x => x, panel: {querySelector: () => null},
  setTimeout(fn) { timers.set(++seq, fn); return seq; },
  clearTimeout(id) { timers.delete(id); }
});
vm.runInContext(source.slice(start, end), ctx);
function next(cmd) {
  const req = requests.shift();
  assert.equal(req && req.cmd, cmd);
  return req;
}
const tick = () => new Promise(resolve => setImmediate(resolve));
async function check() {
  const rendered = [];
  const fail = e => rendered.push(e.message);
  const start = (kind, key = 'database') => ctx.runJob(key, kind, {}, v => rendered.push(v), fail);
  const status = (id, kind = 'db_mysql_rows', state = 'running') => ({job_id: id, kind, state});
  start('db_mysql_rows');
  const old = next('async_job_start');
  start('db_mysql_rows');
  const current = next('async_job_start');
  old.resolve(status('old'));
  current.resolve(status('new'));
  await tick();
  const cancel = next('async_job_cancel');
  assert.equal(cancel.args.job_id, 'old');
  cancel.resolve(status('old', 'db_mysql_rows', 'canceled'));
  const first = next('async_job_status');
  assert.equal(first.args.job_id, 'new');
  first.resolve(status('new'));
  await tick();
  events.async_job_done({job_id: 'new'});
  assert.equal(timers.size, 1);
  [...timers.values()][0]();
  next('async_job_status').resolve({...status('new'), state: 'done', result: 'new table'});
  await tick();
  assert.deepEqual(rendered, ['new table']);

  start('php_list', 'page');
  const late = next('async_job_start');
  ctx.abandonJob('page');
  late.reject(new Error('obsolete failure'));
  start('project_add', 'project');
  const write = next('async_job_start');
  ctx.abandonJob('project');
  write.resolve(status('write', 'project_add'));
  await tick();
  next('async_job_status').resolve(status('write', 'project_add', 'done'));
  await tick();
  assert.deepEqual(rendered, ['new table']);

  start('logs', 'page');
  next('async_job_start').resolve(status('log', 'logs'));
  await tick();
  next('async_job_status').resolve(status('other', 'logs', 'done'));
  await tick();
  assert.equal(rendered.pop(), 'Invalid job status');
  const dialogs = window.typephp.dialog;
  const a = dialogs.open({});
  const b = dialogs.selectDir({});
  await tick();
  next('dialog_open').resolve({});
  assert.equal(requests.length, 0);
  events.dialog_result({path: 'a'});
  assert.equal((await a).path, 'a');
  await tick();
  next('dialog_select_dir').resolve({});
  events.dialog_result({path: 'b'});
  assert.equal((await b).path, 'b');
  events.resize();
  window.outerWidth = 1300;
  events.resize();
  assert.equal(timers.size, 1);
  events.window_event({type: 'close_requested'});
  assert.equal(next('window_state_save').args.width, 1300);
  assert.equal(timers.size, 0);
  assert.equal(requests.length, 0);
  const selected = [];
  ctx.select = id => selected.push(id);
  events.menu_item({id: 'projects'});
  events.menu_item({id: 'logs'});
  events.menu_item({id: 'unknown'});
  assert.deepEqual(selected, ['projects', 'logs']);
  events.menu_item({id: 'display'});
  next('monitors').resolve({displays: [{current: false}, {current: true}]});
  await tick();
  const move = next('monitor_center');
  assert.equal(move.args.index, 0);
  move.resolve({ok: true});
  await tick();
  events.menu_item({id: 'quit'});
  next('window_state_save').resolve({});
  const close = next('window_close');
  assert.equal(close.args.force, true);
  close.resolve({});
  assert.equal(requests.length, 0);
  console.log('Phase 2 UI checks passed');
}
check().catch(error => { console.error(error); process.exitCode = 1; });
