<?php
// Exercise the PHP 7.3 closures without connecting to an actual V10 database.
namespace app\event\controller {
    class PluginAdminBaseController { public $request; }
}
namespace app\admin\model {
    class PluginModel { public function checkPlugin($name,$type){ return $name==='SixResource' && $type==='addon'; } }
    class AuthRuleModel {
        public static $rules=[];
        public function getAdminAuthRule($id){ return self::$rules; }
    }
}
namespace think\facade {
    class Db {
        public static $batches=[], $transactions=0;
        public static function name($name){ return new self; }
        public static function transaction($callback){ self::$transactions++; return $callback(); }
        public function whereIn($key,$ids){ return $this; }
        public function value($key){ return null; }
        public function insert($log){}
        public function insertAll($rows){ self::$batches[]=$rows; }
    }
}
namespace addon\six_resource\logic {
    class Register {
        public static function save($p){ return $p; }
        public static function address($p){ return $p; }
    }
}
namespace {
    use addon\six_resource\controller\AdminController;
    use app\admin\model\AuthRuleModel;
    use think\facade\Db;
    function get_admin_id(){ return $GLOBALS['adminId']; }
    function request(){ return (object)['admin_name'=>'Demo']; }
    function lang($key){ return $key; }
    function json($data){ return $data; }
    function expect($ok){ if(!$ok) throw new RuntimeException('Permission or batch mismatch'); }
    $base=getenv('SIX_PACKAGE_ROOT')?:__DIR__.'/../public/plugins/addon/six_resource';
    require $base.'/logic/Address.php';
    require $base.'/logic/Catalog.php';
    require $base.'/controller/AdminController.php';
    $ctrl=new AdminController();
    $ctrl->request=new class { public function param(){ return ['room'=>'Demo','cidr'=>'192.0.2.0/24']; } };
    $adminId=2;
    AuthRuleModel::$rules=[AdminController::class.'::save'];
    expect($ctrl->save()['status']===403 && Db::$transactions===0);
    AuthRuleModel::$rules[]=AdminController::class.'::setup';
    expect($ctrl->save()['data']===$ctrl->request->param() && Db::$transactions===1);
    expect($ctrl->generate()['status']===403);
    $adminId=1;
    expect($ctrl->generate()['data']['count']===254);
    expect(array_map('count',Db::$batches)===[250,4]);
    expect(Db::$batches[0][0]['ip']==='192.0.2.1' && Db::$batches[1][3]['ip']==='192.0.2.254');
    expect(Db::$batches[1][3]['room']==='Demo');
    echo "PASS permission checks, transactional save and batch generation\n";
}
