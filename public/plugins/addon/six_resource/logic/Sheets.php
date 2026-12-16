<?php
namespace addon\six_resource\logic;

use think\facade\Db;
use InvalidArgumentException as Invalid;

final class Sheets
{
    private const COLUMNS=[
        'room'=>['name'=>'机房名称','address'=>'地址','contact'=>'联系人'],
        'cabinet'=>['room'=>'机房','name'=>'机柜名称','capacity'=>'总 U'],
        'device'=>['code'=>'设备编号','name'=>'名称或配置','type'=>'类型','room'=>'机房',
            'cabinet'=>'机柜名称','unit'=>'起始 U','height'=>'占用 U','state'=>'状态'],
        'local'=>['ip'=>'IP 地址','segment'=>'网段','room'=>'机房','vlan'=>'VLAN','device'=>'设备编号','state'=>'状态'],
        'vlan'=>['room'=>'机房','vlan'=>'VLAN 号','name'=>'名称','segment'=>'关联网段','state'=>'状态'],
        'fiber'=>['code'=>'光纤编号','room'=>'机房','start_point'=>'A 端','end_point'=>'Z 端',
            'start_device'=>'A 端设备编号','end_device'=>'Z 端设备编号','carrier'=>'运营商','vlan'=>'VLAN','state'=>'状态']
    ];

    private static function columns(string $kind): array
    {
        if (!isset(self::COLUMNS[$kind])) throw new Invalid('仅支持本地资源台账');
        return self::COLUMNS[$kind]+['note'=>'备注'];
    }

    public static function download(array $p,bool $host): array
    {
        $kind=$p['kind']??'';
        $fields=self::columns($kind);
        $template=!empty($p['template']);
        $rows=[];
        if (!$template) {
            $rows=Catalog::records($p,$host,true)['list'];
            if ($host && in_array($kind,['local','device'],true)) $fields['owner']='分配时归属';
        }
        return ['filename'=>Catalog::LABEL[$kind].($template?'导入模板':'台账').'.xlsx',
            'base64'=>base64_encode(Workbook::write($fields,$rows))];
    }

    private static function match(string $kind,array $conditions): int
    {
        $id=Catalog::table($kind)->where($conditions)->value('id');
        if (!$id) throw new Invalid('请先登记'.Catalog::LABEL[$kind].' '.implode(' / ',$conditions));
        return (int)$id;
    }

    public static function upload(array $p): array
    {
        $kind=$p['kind']??'';
        $fields=self::columns($kind);
        $binary=base64_decode($p['base64']??'',true);
        if (!$binary || strlen($binary)>5242880) throw new Invalid('请上传不超过 5 MB 的 XLSX 文件');
        $rows=Workbook::read($fields,$binary);
        if (!$rows) throw new Invalid('表格中没有可导入的记录');
        return Db::transaction(static function () use($rows,$kind) {
            foreach ($rows as $row) {
                try {
                    foreach (['device','start_device','end_device'] as $field) {
                        if (($row[$field]??'')!=='') $row[$field.'_id']=self::match('device',['code'=>$row[$field]]);
                    }
                    if (($row['cabinet']??'')!=='') $row['cabinet_id']=self::match('cabinet',['room'=>$row['room'],'name'=>$row['cabinet']]);
                    if (($row['state']??'')==='') $row['state']=$kind==='vlan'?'预留':'空闲';
                    if (($row['type']??'')==='') $row['type']='服务器';
                    Register::save(['kind'=>$kind]+$row);
                } catch (Invalid $e) {
                    throw new Invalid('第 '.$row['_row'].' 行，'.$e->getMessage().'。整批未导入');
                }
            }
            $count=count($rows);
            Catalog::log($kind,0,'Excel 导入',"新增 $count 条");
            return compact('count');
        });
    }
}
