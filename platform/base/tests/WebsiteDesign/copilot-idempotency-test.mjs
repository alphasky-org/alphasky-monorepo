import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {webcrypto} from 'node:crypto';
import vm from 'node:vm';

const view = readFileSync(new URL('../../resources/views/copilt_alphasky.blade.php', import.meta.url), 'utf8');
const fn = view.slice(view.indexOf('function promptOperation('), view.indexOf('async function sendMessage('));
const ctx = vm.createContext({
    crypto: webcrypto, document: {getElementById: () => ({value: 'gemini'})},
    attachedFiles: [], pendingPrompt: null, activeConversationToken: '', activeConversationSurveyId: 0,
});
vm.runInContext(fn,ctx);
const first = ctx.promptOperation('count pages');
assert.match(first.id,/^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/);
ctx.activeConversationToken = 'updated-by-stream';
assert.equal(ctx.promptOperation('count pages').id, first.id);
assert.equal(ctx.promptOperation('count pages').conversation, '');
ctx.attachedFiles = [{name:'sample.txt', size:8,lastModified:0}];
assert.notEqual(ctx.promptOperation('count pages').id, first.id);
const current = ctx.promptOperation('add a form');
ctx.pendingPrompt = null;
assert.notEqual(ctx.promptOperation('add a form').id,current.id);
assert.match(view,/operation_id: operation.id/);
assert.match(view,/if \(!deliveryComplete\) throw[\s\S]*?pendingPrompt = null/);
console.log('Verified UUID, draft retry, changed attachments, completed request, and stream acknowledgment.');
