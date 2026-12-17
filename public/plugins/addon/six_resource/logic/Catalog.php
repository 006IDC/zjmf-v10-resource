<?php
namespace addon\six_resource\logic;

use think\facade\Db;
use InvalidArgumentException as Invalid;

final class Catalog
{
    public const LABEL=['room'=>'机房','cabinet'=>'机柜','device'=>'设备','local'=>'本地 IP','fiber'=>'光纤','vlan'=>'VLAN'];
    private const FIELDS=[
        'room'=>'name|address|contact','cabinet'=>'room|name','device'=>'room|code|name|type',
        'local'=>'ip|room|vlan|segment','fiber'=>'room|code|start_point|end_point|carrier|vlan',
        'vlan'=>'room|name|vlan|segment','ip'=>'ip|segment|device|room|vlan','log'=>'action|target|operator'
    ];

    public static function table(string $kind)
    {
        if (!isset(self::FIELDS[$kind])) throw new Invalid('请选择资源类型');
        return Db::name('addon_six_resource_'.$kind);
    }

    public static function current(string $kind,int $id): array
    {
        if ($id<1 || !($row=self::table($kind)->lock(true)->find($id))) throw new Invalid('记录不存在，请刷新列表');
        return $row;
    }

    public static function text(array $p,string $key,int $max,bool $required=false): string
    {
        $raw=$p[$key]??'';
        if (!is_scalar($raw)) throw new Invalid('字段格式不正确');
        $v=trim((string)$raw);
        if ($required && $v==='') throw new Invalid('请补齐必填项');
        if (mb_strlen($v)>$max) throw new Invalid("字段内容过长，最多 $max 个字符");
        return $v;
    }

    public static function title(string $kind,array $r): string
    {
        switch ($kind) {
            case 'local': return $r['ip'];
            case 'device': case 'fiber': return $r['code'];
            case 'cabinet': return $r['room'].' / '.$r['name'];
            case 'vlan': return $r['room'].' / VLAN '.$r['vlan'];
            default: return $r['name'];
        }
    }

    public static function log(string $kind,int $id,string $action,string $target,string $owner='',string $note=''): void
    {
        $user='#'.get_admin_id().' '.(request()->admin_name??'');
        self::table('log')->insert(['created'=>date('Y-m-d H:i:s'),'kind'=>$kind,'resource_id'=>$id,
            'target'=>mb_substr((self::LABEL[$kind]??'DCIM').' · '.$target,0,230),
            'operator'=>mb_substr($user,0,110),'action'=>$action,'owner'=>$owner,'note'=>$note]);
    }

    public static function options(array $p): array
    {
        $result=[];
        foreach (['room','cabinet','device','vlan'] as $kind) {
            $rows=self::table($kind)->order('id')->select()->toArray();
            $result[$kind.'s']=array_map(static function ($row) use ($kind) {
                $label=self::title($kind,$row);
                if ($kind==='device' || $kind==='vlan') $label.=' · '.$row['name'];
                return ['id'=>$row['id'],'room'=>$row['room']??$row['name'],'label'=>$label,
                    'cabinet_id'=>$row['cabinet_id']??0,'vlan'=>$row['vlan']??'','name'=>$row['name']];
            },$rows);
        }
        return $result;
    }

    public static function records(array $p,bool $host,bool $export=false): array
    {
        $kind=$p['kind']??'';
        $q=self::table($kind);
        $state=self::text($p,'state',24);
        $keyword=self::text($p,'keyword',180);
        $keys=self::FIELDS[$kind].'|note';
        if ($host && in_array($kind,['device','local','log'],true)) $keys.='|owner';
        if ($state!=='' && !in_array($kind,['room','cabinet','log'],true)) $q->where('state',$state);
        if ($keyword!=='') $q->whereLike($keys,'%'.$keyword.'%');
        if (!empty($p['room']) && !in_array($kind,['room','log'],true)) $q->where('room',self::text($p,'room',100));
        if (isset($p['vlan']) && in_array($kind,['local','fiber','vlan'],true)) $q->where('vlan',self::text($p,'vlan',4));
        $count=(clone $q)->count();
        if ($export && $count>20000) throw new Invalid('结果超过两万条，请按条件分批导出');
        if (!$export) $q->page(max(1,(int)($p['page']??1)),max(1,min(100,(int)($p['limit']??20))));
        $rows=$q->order('id',in_array($kind,['ip','local'],true)?'asc':'desc')->select()->toArray();
        if ($kind==='cabinet') $used=self::table('device')->group('cabinet_id')->column('SUM(height)','cabinet_id');
        if ($kind==='device') $cabinets=self::table('cabinet')->column('name','id');
        if (in_array($kind,['local','fiber'],true)) $devices=self::table('device')->column('code','id');
        if ($kind==='vlan') {
            $links=[];
            foreach (['local','fiber'] as $t) {
                $counts=self::table($t)->where('vlan','<>','')->field('room,vlan,COUNT(*) AS n')->group('room,vlan')->select()->toArray();
                foreach ($counts as $r) $links[$t][$r['room']][$r['vlan']]=(int)$r['n'];
            }
        }
        foreach ($rows as &$r) {
            if (!$host) unset($r['owner'],$r['client_id'],$r['host_id']);
            if ($kind==='device') $r['cabinet']=$cabinets[$r['cabinet_id']]??'';
            if ($kind==='local') $r['device']=$devices[$r['device_id']]??'';
            if ($kind==='fiber') foreach (['start_device','end_device'] as $k) $r[$k]=$devices[$r[$k.'_id']]??'';
            if ($kind==='vlan') {
                $r['ip_count']=$links['local'][$r['room']][$r['vlan']]??0;
                $r['fiber_count']=$links['fiber'][$r['room']][$r['vlan']]??0;
            }
            if ($kind==='cabinet') $r['used']=(int)($used[$r['id']]??0);
        }
        return ['count'=>$count,'list'=>$rows];
    }

    public static function summary(array $p): array
    {
        $stats=[]; $segments=[];
        $base=['total'=>0,'used'=>0,'free'=>0,'other'=>0];
        foreach (['local','device','fiber','vlan'] as $kind) {
            $stat=['label'=>self::LABEL[$kind]]+$base;
            $group=$kind==='local'?'room,segment,state':'state';
            $rows=self::table($kind)->field($group.',COUNT(*) AS n')->group($group)->select()->toArray();
            foreach ($rows as $r) {
                $key=['在用'=>'used','空闲'=>'free'][$r['state']]??'other';
                $stat['total']+=$r['n'];
                $stat[$key]+=$r['n'];
                if ($kind==='local') {
                    $index=$r['room']."\0".$r['segment'];
                    $segments[$index]=$segments[$index]??(['room'=>$r['room'],'segment'=>$r['segment']?:'未分段']+$base);
                    $segments[$index]['total']+=$r['n'];
                    $segments[$index][$key]+=$r['n'];
                }
            }
            $stats[]=$stat;
        }
        $total=(int)self::table('cabinet')->sum('capacity');
        $used=(int)self::table('device')->where('cabinet_id','>',0)->sum('height');
        $stats[]=['label'=>'机柜 U 位','total'=>$total,'used'=>$used,'free'=>$total-$used,'other'=>0];
        return ['stats'=>$stats,'segments'=>array_values($segments),'rooms'=>self::table('room')->count(),
            'cabinets'=>self::table('cabinet')->count()];
    }

    public static function save(array $p): array
    {
        return Db::transaction(static function () use ($p) { return Register::save($p); });
    }

    public static function remove(array $p): void
    {
        Db::transaction(static function () use ($p) { Register::remove($p); });
    }

    public static function generate(array $p): array
    {
        $cidr=self::text($p,'cidr',45,true);
        $ips=Address::expand($cidr);
        return Db::transaction(static function () use($p,$cidr,$ips) {
            $item=Register::address(['segment'=>$cidr,'ip'=>$ips[0],'state'=>'空闲']+$p);
            $table=self::table('local');
            $duplicate=$table->whereIn('ip',$ips)->value('ip');
            if ($duplicate) throw new Invalid("地址 $duplicate 已存在，本次未添加");
            foreach (array_chunk($ips,250) as $chunk) {
                $rows=array_map(static function ($ip) use ($item) { return ['ip'=>$ip]+$item; },$chunk);
                self::table('local')->insertAll($rows);
            }
            $count=count($ips);
            self::log('local',0,'批量生成',$cidr,'',$item['room']." · 新增 $count 个地址");
            return compact('count');
        });
    }
}
