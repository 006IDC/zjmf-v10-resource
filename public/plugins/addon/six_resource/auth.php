<?php
$permission=static function ($key,$title,$methods,$url='') {
    return ['title'=>$key,'url'=>$url,'description'=>$title,'auth_rule'=>array_map(static function ($method) {
        return 'addon\\six_resource\\controller\\AdminController::'.$method;
    },$methods)];
};
return [[
    'title'=>'auth_six_resource_group','url'=>'','parent'=>'','description'=>'资源管理',
    'child'=>[
        $permission('auth_six_resource','查看资源管理',['setup','records','summary','options'],'index'),
        $permission('auth_six_resource_edit','维护本地资源',['save','remove','generate']),
        $permission('auth_six_resource_assign','分配及回收资源',['allocate','release']),
        $permission('auth_six_resource_excel','导入导出资源',['sheet','upload']),
        $permission('auth_six_resource_sync','配置 DCIM 和同步 IP',['configure','sync','disconnect']),
    ],
]];
