<?php
// php platform/base/tests/GuestMessageStandaloneTest.php /path/to/installed-cms
use Alphasky\Base\Http\Middleware\GuestMessageCaptcha;
use Alphasky\Base\Supports\GuestQuestion;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

$root = $argv[1] ?? throw new InvalidArgumentException('CMS path required');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default'=>'array','cache.limiter'=>'array','auth.guards.member'=>['driver'=>'session','provider'=>'users']]);
RateLimiter::swap(new Illuminate\Cache\RateLimiter(Cache::store('array')));
$checks = 0;
function expectGuest($valid, $name) {
    global $checks;
    if (!$valid) throw new RuntimeException($name);
    $checks++;
}
function submission(string $uri, array $data=[], string $method='POST', string $guard='web'): Request {
    $req = Request::create('https://site.test/'.$uri, $method, $data, [], [], ['HTTP_ACCEPT'=>'application/json']);
    $route = (new Route($method, $uri, fn()=>null))->middleware($guard);
    $req->setRouteResolver(fn()=>$route);
    if ($guard !== 'api') $req->setLaravelSession(new Store('test', new ArraySessionHandler(30)));
    return $req;
}
function testFields(Request $request): array {
    $q = GuestQuestion::issue($request);
    expectGuest(!isset($q['answer']) && !isset($q['question']) && $q['digits'] === 4, 'image only');
    $key = (new ReflectionMethod(GuestQuestion::class, 'key'))->invoke(null, $request, $q['id']);
    $answer = Cache::get($key);
    expectGuest(is_string($answer) && preg_match('/^[0-9]{4}$/D', $answer), 'four random digits');
    expectGuest(str_ends_with($q['image_url'], '/guest-message/image/'.$q['id']), 'image location');
    $picture = GuestQuestion::image($request, $q['id']);
    expectGuest(getimagesizefromstring($picture)['mime'] === 'image/png', 'valid PNG');
    return ['guest_challenge'=>$q['id'], 'guest_answer'=>strtr((string)$answer,
        array_combine(str_split('0123456789'), preg_split('//u','٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY)))];
}
foreach ([['0124','٠١٢٤',true], ['0124','124',false], ['5555','5555',true], ['0000','۰۰۰۰',true],
          ['0765','0764',false], ['1234','01234',false], ['1234','12a4',false]] as [$code,$input,$expected]) {
    $req = submission('contact/send');
    $id = GuestQuestion::issue($req)['id'];
    $key = (new ReflectionMethod(GuestQuestion::class, 'key'))->invoke(null, $req, $id);
    Cache::put($key, $code, 60);
    $req->merge(['guest_challenge'=>$id,'guest_answer'=>$input]);
    expectGuest(GuestQuestion::consume($req) === $expected, 'four digit validation');
    expectGuest(!Cache::has($key), 'discard code on attempt');
}
$gate = new GuestMessageCaptcha();
$next = function($req) {
    expectGuest(!$req->hasAny(['guest_answer','guest_challenge']), 'consumed fields must not be persisted');
    return response('accepted');
};
foreach (['contact/send','ar/contact/send','visitor-message/send','share-inquiry/send','fob-comment/comments','fob-comment/comments/1/reply','api/v1/contacts','custom-query'] as $path) {
    $guard = $path === 'custom-query' ? 'guest.message' : (str_starts_with($path,'api/') ? 'api' : 'web');
    $req = submission($path, ['user_id'=>1, 'member'=>true], 'POST', $guard);
    expectGuest($gate->handle($req,$next)->getStatusCode() === 422, "missing $path");
    $values = testFields($req);
    $req->merge($values);
    $other = submission($path, $values, 'POST', $guard);
    if ($guard !== 'api') expectGuest(!GuestQuestion::consume($other), 'session binding');
    expectGuest($gate->handle($req,$next)->getStatusCode() === 200, "valid $path");
    $req->merge($values);
    expectGuest(!GuestQuestion::consume($req), 'replay');
    Cache::store('array')->flush();
}
foreach (['login','register','search','checkout','admin/contacts','api/v1/payment'] as $path) {
    expectGuest(!GuestMessageCaptcha::protects(submission($path)), $path);
}
$req = submission('contact/send');
$fields = testFields($req);
$req->merge(['guest_answer'=>['bad']] + $fields);
expectGuest(!GuestQuestion::consume($req), 'malformed');
$req->merge($fields);
expectGuest(!GuestQuestion::consume($req), 'failed answer consumed');
$req->merge(testFields($req));
Illuminate\Support\Carbon::setTestNow(now()->addMinutes(11));
expectGuest(!GuestQuestion::consume($req),'expired');
Illuminate\Support\Carbon::setTestNow();
foreach (['member','web'] as $guard) {
    Auth::guard($guard)->setUser(new GenericUser(['id'=>5]));
    expectGuest($gate->handle(submission('contact/send'),$next)->isOk(), "$guard session");
    Auth::guard($guard)->forgetUser();
}
for ($i=0;$i<13;$i++) $response=$gate->handle(submission('contact/send'),$next);
expectGuest($response->getStatusCode()===429 && $response->headers->has('Retry-After'), 'submit limit');
for ($i=0;$i<31;$i++) $retry=GuestQuestion::retryAfter($req, 'issue', 30);
expectGuest($retry>0, 'issue limit');
$get = submission('contact', [], 'GET');
$html = '<body><form data-guest-message method="post"></form></body>';
$render = fn()=>response($html,200,['Content-Type'=>'text/html']);
expectGuest(str_contains($gate->handle($get,$render)->getContent(),'data-guest-client'), 'custom form loader');
app('router')->post('api/v1/addinquiry', fn()=>null)->middleware(['api','guest.message']);
$apiForm = fn()=>response('<body><form action="/api/v1/addinquiry" method="post"></form></body>',200,['Content-Type'=>'text/html']);
expectGuest(str_contains($gate->handle($get,$apiForm)->getContent(),'data-guest-paths='), 'generated API form');
$search = fn()=>response('<body><form action="/search"></form></body>',200,['Content-Type'=>'text/html']);
expectGuest(!str_contains($gate->handle($get,$search)->getContent(),'data-guest-client'), 'search excluded');
echo "$checks guest-message checks passed\n";
