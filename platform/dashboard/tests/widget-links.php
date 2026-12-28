<?php

// From the root of a local CMS checkout, run php path/to/platform/dashboard/tests/widget-links.php.
use Alphasky\ACL\Models\User;
use Alphasky\Dashboard\Models\DashboardWidget;
use Alphasky\Dashboard\Supports\DashboardWidgetInstance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

require 'vendor/autoload.php';
require_once dirname(__DIR__).'/src/Supports/DashboardWidgetInstance.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
});
if (!app()->environment(['local','testing'])) throw new RuntimeException('Local tests only');
function verifyWidget(bool $pass, string $message): void
{
    if (!$pass) throw new RuntimeException($message);
    echo "OK $message\n";
}
View::prependNamespace('core/dashboard', dirname(__DIR__).'/resources/views');
Route::get('/admin/sample-list', ['uses'=>static fn ()=>'ok','permission'=>'orders.index'])->name('widget.sample');
$user = new User();
$user->forceFill(['super_user'=>true,'id'=>1]);
Auth::guard()->setUser($user);
$instance = new class extends DashboardWidgetInstance {
    public function target(): ?string {return $this->authorizedViewAllRoute();}
};
verifyWidget(!$instance->isAutoLoad() && $instance->getViewAllRoute()===null,'Normal widget defaults');
$link=url('/admin/sample-list');
verifyWidget($instance->setViewAllRoute($link)->setAutoLoad()->target()===$link && $instance->isAutoLoad(),'Authorized list link');
verifyWidget($instance->setViewAllRoute('https://elsewhere.invalid/admin/sample-list')->target()===null,'External link suppressed');
$widget=new DashboardWidget();
$widget->forceFill(['id'=>1,'title'=>'Orders','name'=>'orders','route'=>url('/admin/widgets/orders'),'column'=>'col-md-6',
    'autoLoad'=>true,'viewAllRoute'=>$link,'bodyClass'=>'']);
$settings=[];
$widgetSetting=null;
$predefinedRanges=[];
$html=view('core/dashboard::widgets.base',compact('widget','settings','widgetSetting','predefinedRanges'))->render();
verifyWidget(str_contains($html,'data-bb-auto-load="true"') && str_contains($html,'href="'.$link.'"'),'Separate feed and list links');
$chart=view('core/dashboard::partials.chart',['options'=>['series'=>[['name'=>'<test>','data'=>[1,2]]]]])->render();
verifyWidget(str_contains($chart,'data-bb-chart') && !str_contains($chart,'<test>'),'Escaped chart options');
$avatar=view('core/dashboard::partials.avatar',['name'=>'مريم علي'])->render();
verifyWidget(str_contains($avatar,'مع'),'Arabic initials');
Auth::forgetGuards();
verifyWidget($instance->setViewAllRoute($link)->setAutoLoad(false)->target()===null && !$instance->isAutoLoad(),'No anonymous list link');
verifyWidget($instance->getStatsDescription()===null,'Descriptions are optional');
verifyWidget($instance->setStatsDescription('Available')->getStatsDescription()==='Available','Plain stat description');
verifyWidget($instance->setStatsDescription(fn ($widget) => $widget===$instance ? 'Recent' : null)->getStatsDescription()==='Recent','Lazy stat description');
