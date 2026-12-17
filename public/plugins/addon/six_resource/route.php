<?php
use app\http\middleware\CheckAdmin;
use app\http\middleware\ParamFilter;
use think\facade\Route;

Route::group(DIR_ADMIN.'/v1', static function () {
    foreach (['setup','records','save','remove','configure','sync','disconnect','summary','options','allocate','release','generate','sheet','upload'] as $action) {
        $method=in_array($action,['setup','records','summary','options','sheet'],true) ? 'get' : 'post';
        Route::{$method}('six_resource/'.$action,'\\addon\\six_resource\\controller\\AdminController@'.$action)
            ->append(['_plugin'=>'six_resource','_controller'=>'admin','_action'=>$action]);
    }
})->middleware([ParamFilter::class,CheckAdmin::class]);
return 1;
