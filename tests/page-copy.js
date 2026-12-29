// Run the actual success handlers in both the authored and shipped scripts.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

for (const file of ['js/cmsadmin.js', 'dist/main.js']) {
    const code = fs.readFileSync(__dirname + '/../src/admin/resources/' + file, 'utf8');
    for (const [method, canOpen, destination] of [
        ['createDeepPageCopy', undefined, []],
        ['createDeepPageCopyAsTemplate', true, ['custom.cmsdraft']],
        ['createDeepPageCopyAsTemplate', false, []],
    ]) {
        const start = code.indexOf('$scope.' + method + ' = function');
        assert.notEqual(start, -1);
        const calls = [];
        const messages = [];
        const $scope = {id: 1, menuDataReload() {}, togglePageSettingsOverlay() {}};
        vm.runInNewContext(code.slice(start, code.indexOf('};', start) + 2), {
            $scope,
            $http: {post: () => ({then: success => success()})},
            $state: {go: state => calls.push(state)},
            AdminToastService: {success: message => messages.push(message)},
            i18n: {js_page_create_copy_success: 'copy', js_page_create_copy_as_template_success: 'template'},
        });
        $scope[method](canOpen);
        assert.deepEqual(messages, [canOpen === undefined ? 'copy' : 'template']);
        assert.deepEqual(calls, destination, file + ' ' + method + ' ' + canOpen);
    }
}
