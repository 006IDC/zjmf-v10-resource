<?php
namespace addon\six_resource\logic;

use app\common\model\HostModel;
use think\facade\Db;
use InvalidArgumentException as Invalid;

final class Allocation
{
    private static function product(int $id,int $client): array
    {
        if ($id<1 || $client<1) throw new Invalid('请选择 V10 产品');
        // Use the same administrative view as the product selector, including data restrictions.
        $result=(new HostModel())->hostList(['host_id'=>$id,'page'=>1,'limit'=>1,'sort'=>'desc']);
        $host=$result['list'][0]??[];
        if ((int)($host['id']??0)!==$id || (int)($host['client_id']??0)!==$client ||
            !in_array($host['status']??'',['Active','Grace','Pending','Suspended','Failed'],true)) {
            throw new Invalid('产品不可分配或归属已变化，请重新选择');
        }
        $name=$host['client_name']??'';
        $product=trim(($host['product_name']??'').' '.($host['name']??''));
        return ['host_id'=>$id,'client_id'=>$client,'owner'=>mb_substr("#$client $name · 产品 #$id $product",0,255)];
    }

    public static function change(array $p,bool $release): void
    {
        $kind=$p['kind']??'';
        if (!in_array($kind,['device','local'],true)) throw new Invalid('仅可分配本地 IP 或设备');
        $id=(int)($p['id']??0);
        $host=(int)($p['host_id']??0);
        $fields=$release ? ['host_id'=>0,'client_id'=>0,'owner'=>''] : self::product($host,(int)($p['client_id']??0));
        $note=Catalog::text($p,'note',255);
        Db::transaction(static function () use($kind,$id,$host,$release,$fields,$note) {
            $row=Catalog::current($kind,$id);
            if ($release) {
                if (!$host || $host!==(int)$row['host_id']) throw new Invalid('分配记录已变化，请刷新后再回收');
            } else {
                if ($row['state']!=='空闲' || $row['host_id']) throw new Invalid('仅可分配空闲资源');
                if ($kind==='local' && $row['device_id']) {
                    $parent=Catalog::current('device',(int)$row['device_id']);
                    if ($parent['type']==='服务器' && $parent['host_id'] && (int)$parent['host_id']!==$host) {
                        throw new Invalid('关联服务器已分配给其他产品');
                    }
                }
                if ($kind==='device' && $row['type']==='服务器' &&
                    Catalog::table('local')->where('device_id',$id)->whereNotIn('host_id',[0,$host])->count()) {
                    throw new Invalid('该服务器下有地址分配给其他产品，请先核对');
                }
            }
            Catalog::table($kind)->where('id',$id)->update($fields+['state'=>$release?'空闲':'在用']);
            Catalog::log($kind,$id,$release?'回收':'分配',Catalog::title($kind,$row),$release?$row['owner']:$fields['owner'],$note);
        });
    }
}
