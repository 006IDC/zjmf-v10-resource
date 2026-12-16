<?php
namespace addon\six_resource\logic;

use InvalidArgumentException as Invalid;

/** All calls run in the caller's transaction, including imports. */
final class Register
{
    private static function integer($value,int $min,int $max): int
    {
        if (!is_scalar($value) || !ctype_digit((string)$value) || $value<$min || $value>$max) {
            throw new Invalid("请输入 $min 到 $max 的整数");
        }
        return (int)$value;
    }

    private static function choice(array $p,string $key,array $values): string
    {
        $v=$p[$key]??$values[0];
        if (!in_array($v,$values,true)) throw new Invalid('请选择有效的类型或状态');
        return $v;
    }

    private static function room(array $p): string
    {
        $name=Catalog::text($p,'room',100,true);
        $row=Catalog::table('room')->where('name',$name)->lock(true)->find();
        if (!$row) throw new Invalid('请先登记机房 '.$name);
        return $row['name'];
    }

    public static function address(array $p): array
    {
        $room=self::room($p);
        $ip=Address::normalize(Catalog::text($p,'ip',45,true));
        $segment=Address::segment($ip,Catalog::text($p,'segment',60));
        $vlan=Catalog::text($p,'vlan',4);
        if ($vlan!=='') $vlan=(string)self::integer($vlan,1,4094);
        $device=(int)($p['device_id']??0);
        if ($device && Catalog::current('device',$device)['room']!==$room) throw new Invalid('设备与地址必须在同一机房');
        return compact('ip','segment','room','vlan')+['device_id'=>$device,
            'state'=>self::choice($p,'state',['空闲','预留','故障']),'note'=>Catalog::text($p,'note',255)];
    }

    private static function device(array $p,int $id): array
    {
        $room=self::room($p);
        $cabinet=(int)($p['cabinet_id']??0);
        $height=self::integer(($p['height']??'')===''?1:$p['height'],1,100);
        $unit=0;
        if ($cabinet) {
            $rack=Catalog::current('cabinet',$cabinet);
            if ($rack['room']!==$room) throw new Invalid('所选机柜不在该机房');
            $unit=self::integer($p['unit']??'',1,100);
            $last=$unit+$height-1;
            if ($last>$rack['capacity']) throw new Invalid('设备超出机柜高度');
            $collision=Catalog::table('device')->where('cabinet_id',$cabinet)->where('id','<>',$id)
                ->where('unit','<=',$last)->whereRaw('unit + height > ?',[$unit])->lock(true)->find();
            if ($collision) throw new Invalid('U 位已被占用，请核对设备 '.$collision['code']);
        }
        return compact('room','unit','height')+['cabinet_id'=>$cabinet,'code'=>Catalog::text($p,'code',80,true),
            'name'=>Catalog::text($p,'name',130,true),'type'=>self::choice($p,'type',['服务器','交换机','路由器','其他']),
            'state'=>self::choice($p,'state',['空闲','维护'])];
    }

    private static function data(string $kind,array $p,int $id): array
    {
        switch ($kind) {
            case 'room':
                return ['name'=>Catalog::text($p,'name',100,true),'address'=>Catalog::text($p,'address',180),
                    'contact'=>Catalog::text($p,'contact',100)];
            case 'cabinet':
                return ['room'=>self::room($p),'name'=>Catalog::text($p,'name',80,true),
                    'capacity'=>self::integer(($p['capacity']??'')===''?42:$p['capacity'],1,100)];
            case 'device': return self::device($p,$id);
            case 'local': return self::address($p);
            case 'fiber':
                $data=['room'=>self::room($p)]+Inventory::item($p);
                foreach (['start_device_id','end_device_id'] as $key) {
                    $data[$key]=(int)($p[$key]??0);
                    if ($data[$key] && Catalog::current('device',$data[$key])['room']!==$data['room']) throw new Invalid('端点设备与光纤必须在同一机房');
                }
                return $data;
            case 'vlan': return ['room'=>self::room($p)]+Inventory::item($p);
            default: throw new Invalid('请选择本地资源');
        }
    }

    private static function references(string $kind,array $old,?array $new): void
    {
        $id=$old['id'];
        if (!empty($old['host_id'])) throw new Invalid('请先回收已分配资源');
        if ($kind==='room' && $old['name']!==($new['name']??null)) {
            foreach (['cabinet','device','local','fiber','vlan'] as $type) {
                if (Catalog::table($type)->where('room',$old['name'])->count()) throw new Invalid('机房内仍有资源，不能删除或改名');
            }
        }
        if ($kind==='cabinet') {
            $rows=Catalog::table('device')->where('cabinet_id',$id)->select();
            foreach ($rows as $device) {
                if (!$new || $old['room']!==$new['room']) throw new Invalid('请先移出机柜内设备');
                if ($device['unit']+$device['height']-1>$new['capacity']) throw new Invalid('调整后将超出机柜容量');
            }
        }
        if ($kind==='device') {
            if ((!$new || $old['room']!==$new['room']) && Catalog::table('fiber')->where('start_device_id|end_device_id',$id)->count()) throw new Invalid('该设备仍有关联光纤');
            if ((!$new || $old['room']!==$new['room']) && Catalog::table('local')->where('device_id',$id)->count()) throw new Invalid('请先解除关联 IP');
        }
        if ($kind==='vlan' && (!$new || $new['vlan']!==(string)$old['vlan'] || $new['room']!==$old['room'])) {
            foreach (['local','fiber'] as $type) {
                if (Catalog::table($type)->where(['vlan'=>$old['vlan'],'room'=>$old['room']])->count()) throw new Invalid('VLAN 已关联 IP 或光纤，请先解除关联');
            }
        }
    }

    public static function save(array $p): array
    {
        $kind=$p['kind']??'';
        $id=(int)($p['id']??0);
        $data=self::data($kind,$p,$id)+['note'=>Catalog::text($p,'note',255)];
        $keys=['room'=>['name'],'cabinet'=>['room','name'],'device'=>['code'],'local'=>['ip'],'fiber'=>['code'],'vlan'=>['room','vlan']];
        $unique=array_intersect_key($data,array_flip($keys[$kind]));
        if (Catalog::table($kind)->where($unique)->where('id','<>',$id)->count()) {
            throw new Invalid(Catalog::LABEL[$kind].'已存在，请检查 '.Catalog::title($kind,$data));
        }
        $title=Catalog::title($kind,$data);
        if ($id) {
            $old=Catalog::current($kind,$id);
            self::references($kind,$old,$data);
            Catalog::table($kind)->where('id',$id)->update($data);
            $before=Catalog::title($kind,$old);
            Catalog::log($kind,$id,'编辑',$title,'',$before===$title?'':'原记录 '.$before);
        } else {
            $id=Catalog::table($kind)->insertGetId($data);
            Catalog::log($kind,$id,'新增',$title);
        }
        return ['id'=>$id];
    }

    public static function remove(array $p): void
    {
        $kind=$p['kind']??'';
        if (!isset(Catalog::LABEL[$kind])) throw new Invalid('仅可删除本地台账记录');
        $id=(int)($p['id']??0);
        $old=Catalog::current($kind,$id);
        self::references($kind,$old,null);
        Catalog::table($kind)->where('id',$id)->delete();
        Catalog::log($kind,$id,'删除',Catalog::title($kind,$old));
    }
}
