// Exercise the production handlers with a deferred native dialog.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(__dirname + '/../ui/app.js', 'utf8');
const functions = ['esc', 'icon', 'btn', 'configNotice', 'directiveId', 'configRow', 'confirmChange', 'saveDirective', 'projectPhp'];
const calls = [], toasts = [], loads = [], errors = [];
let confirm;
const ctx = vm.createContext({
  pageVersion: 1, selectedPath: '/php/a', current: 'fpm_status', installs: [],
  lastEdit: null, overviewCache: null,
  window: {typephp: {dialog: {confirm() { return new Promise(resolve => { confirm = resolve; }); }}}},
  t: key => key, badge: () => '', showActionError: e => errors.push(e),
  showToast: m => toasts.push(m), load: name => loads.push(name),
  invoke(cmd, args) {
    calls.push([cmd, args]);
    return Promise.resolve({ok: true, changed: true, file: args.file, revision: 'new'});
  }
});
for (const name of functions) {
  const begin = source.indexOf('  function ' + name + '(');
  const end = source.indexOf('\n  }', begin);
  assert(begin >= 0 && end > begin, name);
  vm.runInContext(source.slice(begin, end + 4), ctx);
}
const tick = () => new Promise(resolve => setImmediate(resolve));
async function check() {
  const item = {key:'pm.max_children', source:'/a & b/pool.conf', section:'<one>', line:2, revision:'old', value:'3', writable:true};
  const other = {...item, section:'two', line:4};
  const id = ctx.directiveId(other);
  assert(!ctx.configRow(item, 'fpm', id, true).includes('data-fpm-input'));
  assert(ctx.configRow(other, 'fpm', id, true).includes('data-fpm-input'));
  assert(!ctx.configRow(other, 'fpm', id, false).includes('data-fpm-save'));
  assert(ctx.configRow(item, 'fpm', id, true).includes('&lt;one&gt;'));
  ctx.fpmData = {config_items:[item, other], install_path:ctx.selectedPath};
  const button = {getAttribute: () => id, closest: () => ({querySelector: () => ({value:'9'})})};
  ctx.saveDirective(button, true);
  confirm({confirmed:false});
  await tick();
  assert(!button.disabled && !calls.length);
  ctx.saveDirective(button, true);
  ctx.pageVersion++;
  confirm({confirmed:true});
  await tick();
  assert(!calls.length);
  ctx.saveDirective(button, true);
  confirm({confirmed:true});
  await tick();
  assert.equal(calls[0][0], 'fpm_config_set');
  assert.equal(calls[0][1].line, 4);
  assert.equal(calls[0][1].revision, 'old');
  assert.equal(calls[0][1].path, '/php/a');
  assert.equal(ctx.lastEdit.revision, 'new');
  assert(ctx.configNotice(ctx.fpmData, 'fpm').includes('data-config-undo'));
  assert.equal(ctx.configNotice({install_path:'/php/b'}, 'fpm'), '');
  assert.deepEqual(loads, ['fpm_status']);
  assert.equal(errors.length, 0);
  assert(ctx.projectPhp({php_path:'missing', path:'/one'}).includes('php.missing'));
  ctx.installs = [{version:'8.5.0',path:'/php/a'}];
  assert(ctx.projectPhp({php_path:'/php/a',path:'/one'}).includes('data-project-inspect="/php/a"'));
  console.log('Config confirmation, pool selection and project UI passed');
}
check().catch(error => { console.error(error); process.exitCode = 1; });
