<?php
namespace addon\six_resource\controller;

use app\event\controller\PluginAdminBaseController;
use app\admin\model\PluginModel;
use app\admin\model\AuthRuleModel;
use InvalidArgumentException;

class AdminController extends PluginAdminBaseController
{
    private function respond(string $action)
    {
        try {
            $uid=(int)get_admin_id();
            if (!$uid || !(new PluginModel())->checkPlugin('SixResource','addon')) {
                return json(['status'=>403,'msg'=>'请检查登录和插件启用状态']);
            }
            $rules=$uid===1 ? [] : (new AuthRuleModel())->getAdminAuthRule($uid);
            $can=static function ($method) use ($uid,$rules) {
                return $uid===1 || in_array(self::class.'::'.$method,$rules,true);
            };
            $host=$uid===1 || in_array('app\\admin\\controller\\HostController::hostList',$rules,true);
            if (!$can($action) || !$can('setup') || ($action==='upload' && !$can('save')) ||
                (in_array($action,['allocate','release'],true) && !$host)) return json(['status'=>403,'msg'=>'无权进行此操作']);
            $p=$this->request->param();
            if ($action==='setup') {
                $data=\addon\six_resource\logic\Inventory::setup($can('save'),$can('configure'))+[
                    'assign'=>$can('allocate') && $host,'excel'=>$can('sheet')
                ];
            } elseif ($action==='records') {
                $data=\addon\six_resource\logic\Catalog::records($p,$host);
            } elseif ($action==='sheet') {
                $data=\addon\six_resource\logic\Sheets::download($p,$host);
            } elseif ($action==='upload') {
                $data=\addon\six_resource\logic\Sheets::upload($p);
            } elseif ($action==='allocate' || $action==='release') {
                $data=\addon\six_resource\logic\Allocation::change($p,$action==='release');
            } elseif ($action==='disconnect') {
                \addon\six_resource\logic\Inventory::disconnect();
            } elseif (in_array($action,['configure','sync'],true)) {
                $data=\addon\six_resource\logic\Inventory::$action($p);
            } else {
                $data=\addon\six_resource\logic\Catalog::$action($p);
            }
            return json(['status'=>200,'msg'=>lang('success_message'),'data'=>$data??[]]);
        } catch (InvalidArgumentException $e) {
            return json(['status'=>400,'msg'=>$e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('SixResource '.$action.' '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
            return json(['status'=>400,'msg'=>'操作未完成，请刷新后核对或查看服务器日志']);
        }
    }

    public function setup() { return $this->respond(__FUNCTION__); }
    public function records() { return $this->respond(__FUNCTION__); }
    public function save() { return $this->respond(__FUNCTION__); }
    public function remove() { return $this->respond(__FUNCTION__); }
    public function configure() { return $this->respond(__FUNCTION__); }
    public function disconnect() { return $this->respond(__FUNCTION__); }
    public function sync() { return $this->respond(__FUNCTION__); }
    public function summary() { return $this->respond(__FUNCTION__); }
    public function options() { return $this->respond(__FUNCTION__); }
    public function allocate() { return $this->respond(__FUNCTION__); }
    public function release() { return $this->respond(__FUNCTION__); }
    public function generate() { return $this->respond(__FUNCTION__); }
    public function sheet() { return $this->respond(__FUNCTION__); }
    public function upload() { return $this->respond(__FUNCTION__); }
}
