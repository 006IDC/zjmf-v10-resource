<?php
namespace addon\six_resource;

use addon\six_resource\logic\Inventory;

class SixResource extends \app\common\lib\Plugin
{
    public $info = [
        'name'=>'SixResource', 'title'=>'资源管理', 'author'=>'006IDC', 'version'=>'1.1.1',
        'description'=>'独立管理 IP、设备、机房、光纤和 VLAN，关联客户产品并记录分配和回收。可选同步 DCIM。卸载保留台账，清除同步配置与 IP 缓存。'
    ];

    public function install()
    {
        if (PHP_VERSION_ID < 70300 || !extension_loaded('openssl') || !extension_loaded('mbstring') || !class_exists('ZipArchive') || !class_exists('DOMDocument')) {
            throw new \RuntimeException('需要 PHP 7.3 或更高版本及 OpenSSL、mbstring、zip、DOM 扩展');
        }
        Inventory::install();
        return true;
    }

    public function upgrade() { return $this->install(); }

    public function uninstall()
    {
        Inventory::disconnect();
        return true;
    }
}
