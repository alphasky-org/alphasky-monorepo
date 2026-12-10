<?php

use Alphasky\ACL\Models\User;
use Alphasky\Base\Supports\WebsiteDesign\CopilotSettings;
use Alphasky\Base\Supports\WebsiteDesign\ManualSiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$host = $argv[1];
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$owner = User::where('super_user', 1)->firstOrFail();
auth()->guard('web')->setUser($owner);
request()->setUserResolver(fn () => $owner);
$manual = new ManualSiteSettings();
$chat = new CopilotSettings();
$check = static function (bool $condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$id = Str::uuid()->toString();
$download = static fn () => throw new LogicException('Unexpected package download');
DB::beginTransaction();
try {
    $catalog = $manual->catalog();
    $group = $catalog['groups']['datatables'];
    $field = 'datatables_default_enable_responsive';
    $new = (string)$group['fields'][$field]['value'] === '1' ? '0' : '1';
    $input = ['group'=>'datatables', 'version'=>$group['revision'], 'request_id'=>$id, 'values'=>[$field=>$new]];
    $check($catalog['form_version'] === 1, 'Manual form schema missing');
    $second = 'datatables_default_show_export_button';
    $input['values'][$second] = (string) $group['fields'][$second]['value'] === '1' ? '0' : '1';
    $saved = $manual->save($input);
    $check($saved['verified'] === true, 'Mobile setting was not verified');
    $check($manual->save($input) === $saved, 'An identical mobile retry lost the successful result');
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $request = json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
    echo json_encode((new Alphasky\Base\Supports\WebsiteDesign\ManualSiteSettings())->save($request), JSON_THROW_ON_ERROR);
    PHP;
    $process = new Process([PHP_BINARY, '-r', $worker], realpath($host), null, json_encode($input, JSON_THROW_ON_ERROR), 10);
    $process->mustRun();
    $check(json_decode($process->getOutput(), true, 64, JSON_THROW_ON_ERROR) === $saved, 'Fresh worker did not reuse durable receipt');
    $reordered = array_replace($input, ['values'=>array_reverse($input['values'], true)]);
    $check($manual->save($reordered) === $saved, 'Object key order changed the request identity');
    foreach ([
        [array_replace($input, ['request_id'=>(string)Str::uuid()]), 'settings_changed'],
        [array_replace($input, ['values'=>[$field=>$new]]), 'settings_operation_conflict'],
        [array_replace($input, ['group'=>'general']), 'settings_operation_conflict'],
        [array_replace($input, ['version'=>str_repeat('f', 64)]), 'settings_operation_conflict'],
        [array_replace($input, ['confirmed'=>true]), 'settings_operation_conflict'],
    ] as [$retry, $expectedError]) {
        try {
            $manual->save($retry);
            throw new LogicException('A stale or mismatched request succeeded');
        } catch (RuntimeException $error) {
            $check($error->getMessage() === $expectedError, 'Wrong conflict response for manual save');
        }
    }
    $receipt = json_decode(file_get_contents(storage_path('app/private/design-settings/'.$id.'.json')), true, 64, JSON_THROW_ON_ERROR);
    $check(array_keys($receipt) === ['hash','status','result'] && !isset($receipt['result']['values']), 'Completed receipt retained setting values');
    $context = $chat->context($owner);
    $check(isset($context['admin_links']['screen.pages.index']), 'No link to native pages');
    $readId = Str::uuid()->toString();
    $read = ['request_id'=>$readId, 'settings_plan'=>['version'=>1, 'action'=>'settings.read', 'group'=>'datatables', 'fields'=>[$field]]];
    $event = $chat->remember($owner, $read);
    $check(!$event['requires_confirmation'] && !isset($event['settings_plan']), 'Incorrect read preview');
    $observed = $chat->execute($owner, $readId, false, $download);
    $check((string)$observed['observation']['values'][$field] === $new, 'Copilot did not see mobile edit');

    setting()->set($field, $new === '1' ? '0' : '1', true)->save();
    $check($manual->save($input) === $saved, 'An older successful operation could not be acknowledged');
    $check((string) setting($field) !== $new, 'Replay wrongly reverted a later edit');

    $other = new User();
    $other->id = -1;
    try {
        $chat->execute($other, $readId, false, $download);
        throw new LogicException('Proposal was redeemable by another admin');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
        $check($error->getStatusCode() === 410, 'Unexpected cross-account response');
    }
    echo "Verified native save, replay without rewriting, ordered-key identity, conflicts, scoped receipts, authorized links and actor isolation.\n";
} finally {
    DB::rollBack();
    @unlink(storage_path('app/private/design-settings/'.$id.'.json'));
    setting()->load(true);
}
