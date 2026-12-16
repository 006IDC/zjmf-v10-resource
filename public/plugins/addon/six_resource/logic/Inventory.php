<?php
namespace addon\six_resource\logic;

use think\facade\Db;
use InvalidArgumentException as Invalid;

final class Inventory
{
    private const CONFIG='addon_six_resource_config';
    private const IP='addon_six_resource_ip';
    private const TABLES=['ip'=>self::IP,'fiber'=>'addon_six_resource_fiber','vlan'=>'addon_six_resource_vlan'];
    private const STATES=['fiber'=>['空闲','在用','故障'],'vlan'=>['空闲','在用','预留']];
    public static function install(): void
    {
        $common="id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room VARCHAR(100) NOT NULL,
            vlan VARCHAR(40) NOT NULL, state VARCHAR(24) NOT NULL, note VARCHAR(255) NOT NULL";
        $tables=[
            self::CONFIG=>"id INT PRIMARY KEY, secret TEXT NOT NULL, synced BIGINT NOT NULL DEFAULT 0",
            self::IP=>"$common, ip VARCHAR(45) NOT NULL, segment VARCHAR(120) NOT NULL,
                device VARCHAR(160) NOT NULL, INDEX address_idx(ip)",
            self::TABLES['fiber']=>"$common, code VARCHAR(80) NOT NULL UNIQUE, start_point VARCHAR(120) NOT NULL,
                end_point VARCHAR(120) NOT NULL, carrier VARCHAR(100) NOT NULL",
            self::TABLES['vlan']=>"$common, name VARCHAR(100) NOT NULL, segment VARCHAR(120) NOT NULL,
                UNIQUE KEY room_vlan(room,vlan)"
        ];
        foreach ($tables as $table=>$fields) {
            $name=Db::name($table)->getTable();
            Db::execute("CREATE TABLE IF NOT EXISTS $name ($fields) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        Schema::install();
    }

    public static function disconnect(): void
    {
        Db::transaction(static function () {
            Db::name(self::CONFIG)->where('id',1)->delete();
            Db::name(self::IP)->where('id','>',0)->delete();
        });
    }

    public static function setup(bool $manage,bool $admin): array
    {
        $cfg=Db::name(self::CONFIG)->find(1);
        $result=['manage'=>$manage,'admin'=>$admin,'configured'=>(bool)$cfg,
            'count'=>Db::name(self::IP)->count(),'last_sync'=>empty($cfg['synced'])?'':date('Y-m-d H:i:s',$cfg['synced'])];
        if ($admin && $cfg) {
            try {
                $conn=Vault::open($cfg['secret']);
                $result+=['source'=>$conn['source'],'username'=>$conn['username']];
            } catch (Invalid $e) {
                $result['configured']=false;
            }
        }
        return $result;
    }

    private static function writable(array $p): string
    {
        $kind=$p['kind']??'';
        if (!isset(self::STATES[$kind])) throw new Invalid('仅可维护光纤和 VLAN');
        return $kind;
    }

    public static function item(array $p): array
    {
        $kind=self::writable($p);
        $fields=['room'=>100,'note'=>255,'state'=>24,'vlan'=>4]+($kind==='fiber' ?
            ['code'=>80,'start_point'=>120,'end_point'=>120,'carrier'=>100] : ['name'=>100,'segment'=>120]);
        $data=[];
        foreach ($fields as $field=>$max) {
            $v=trim($p[$field]??'');
            if (mb_strlen($v)>$max) throw new Invalid('内容过长，请缩短后再保存');
            if ($v==='' && !in_array($field,['note','carrier','segment'],true) && !($kind==='fiber' && $field==='vlan')) {
                throw new Invalid('请补齐必填项');
            }
            $data[$field]=$v;
        }
        if (!in_array($data['state'],self::STATES[$kind],true)) throw new Invalid('状态无效');
        if ($data['vlan']!=='' && (!preg_match('/^[1-9][0-9]{0,3}$/D',$data['vlan']) || (int)$data['vlan']>4094)) {
            throw new Invalid('VLAN 号应为 1 至 4094 的整数');
        }
        return $data;
    }

    public static function configure(array $p): void
    {
        $source=Dcim::address(trim($p['source']??''));
        $username=trim($p['username']??'');
        $password=$p['password']??'';
        if ($username==='' || mb_strlen($username)>128 || !is_string($password)) throw new Invalid('请核对 API 用户名和密码');
        Db::transaction(static function () use($source,$username,$password) {
            $row=Db::name(self::CONFIG)->lock(true)->find(1);
            $old=[];
            if ($row) {
                try { $old=Vault::open($row['secret']); } catch (Invalid $e) { $old=[]; }
            }
            $same=$old && $source===$old['source'] && $username===$old['username'];
            if ($password==='') {
                if (!$same) throw new Invalid('首次配置或更换地址、用户名时需填写 API 密码');
                $password=$old['password'];
            }
            $value=['secret'=>Vault::seal(compact('source','username','password'))];
            if (!$same) {
                $value['synced']=0;
                Db::name(self::IP)->where('id','>',0)->delete();
            }
            if ($row) Db::name(self::CONFIG)->where('id',1)->update($value);
            else Db::name(self::CONFIG)->insert(['id'=>1]+$value);
        });
    }

    public static function sync(array $p): array
    {
        if (!extension_loaded('curl')) throw new Invalid('同步 DCIM 需要启用 PHP cURL 扩展');
        $secret=Db::name(self::CONFIG)->where('id',1)->value('secret');
        if (!$secret) throw new Invalid('请先配置 DCIM');
        $addresses=Dcim::fetch(Vault::open($secret));
        Db::transaction(static function () use($addresses,$secret) {
            $cfg=Db::name(self::CONFIG)->lock(true)->find(1);
            if (!$cfg || $cfg['secret']!==$secret) throw new Invalid('配置已更改，请重新同步');
            Db::name(self::IP)->where('id','>',0)->delete();
            foreach (array_chunk($addresses,250) as $chunk) Db::name(self::IP)->insertAll($chunk);
            Db::name(self::CONFIG)->where('id',1)->update(['synced'=>time()]);
        });
        return ['count'=>count($addresses)];
    }
}
