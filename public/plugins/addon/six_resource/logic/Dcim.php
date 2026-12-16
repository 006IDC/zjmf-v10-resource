<?php
namespace addon\six_resource\logic;

use InvalidArgumentException as Invalid;

/** DCIM classic HTTPS API. Deliberately restricted to the two inventory lists. */
final class Dcim
{
    public static function address(string $input): string
    {
        $url=rtrim($input,'/');
        $parts=parse_url($url);
        if (!filter_var($url,FILTER_VALIDATE_URL) || ($parts['scheme']??'')!=='https' ||
            array_intersect(array_keys($parts),['query','fragment','user','pass']) ||
            strpos($url,'\\')!==false || strlen($url)>500) {
            throw new Invalid('请填写有效的 HTTPS 根地址，不含账号、参数或片段');
        }
        return $url;
    }

    public static function fetch(array $cfg): array
    {
        $base=self::address($cfg['source']);
        return self::inventory(static function ($action,$params) use ($base,$cfg) {
            $ch=curl_init($base.'/index.php?m=api&a='.$action);
            curl_setopt_array($ch,[
                CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>15,
                CURLOPT_POSTFIELDS=>http_build_query($params+['username'=>$cfg['username'],'password'=>$cfg['password']])
            ]);
            $body=curl_exec($ch);
            if ($body===false || curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200) {
                throw new Invalid('连接 DCIM 失败，请检查 HTTPS 地址、证书和访问授权');
            }
            $data=json_decode($body,true);
            if (!is_array($data) || !in_array($data['status']??200,[200,'200','success',true,1,'1'],true)) {
                throw new Invalid('DCIM 返回异常，请检查 API 账号、密码和授权 IP');
            }
            return $data['data']??$data;
        });
    }

    private static function listing(callable $request,string $action,array $args=[]): \Generator
    {
        $seen=[];
        $total=null;
        for ($page=1; ; $page++) {
            $reply=$request($action,$args+['listpages'=>500,'page'=>$page,'orderby'=>'id','sorting'=>'asc']);
            if (!is_array($reply['listing']??null) || !isset($reply['sum']) ||
                !ctype_digit((string)$reply['sum']) || ($total!==null && $total!==(int)$reply['sum'])) {
                throw new Invalid('DCIM 列表不完整，原 IP 记录未更改');
            }
            $total=(int)$reply['sum'];
            foreach ($reply['listing'] as $row) {
                $id=(int)($row['id']??0);
                if ($id<1 || isset($seen[$id])) throw new Invalid('DCIM 分页重复或记录缺失，原 IP 记录未更改');
                $seen[$id]=true;
                yield $row;
            }
            if (count($seen)===$total) break;
            if (!$reply['listing'] || count($seen)>$total) throw new Invalid('DCIM 数量不符，原 IP 记录未更改');
        }
    }

    public static function inventory(callable $request): array
    {
        $result=[];
        foreach (self::listing($request,'ipsListing') as $group) {
            $id=(int)$group['id'];
            foreach (self::listing($request,'ipListing',['ipsid'=>$id]) as $row) {
                $ip=trim($row['ipaddress']??'');
                if (!filter_var($ip,FILTER_VALIDATE_IP) || (int)($row['ipsid']??$id)!==$id) {
                    throw new Invalid('DCIM 地址或网段不符，原 IP 记录未更改');
                }
                $device='';
                foreach (['hname','sname','pname'] as $key) {
                    if (!empty($row[$key])) { $device=$row[$key]; break; }
                }
                $fault=filter_var($row['fault']??false,FILTER_VALIDATE_BOOLEAN);
                $used=$device!=='' || (int)($row['relid']??0)>0 || (int)($row['intranet_id']??0)>0;
                $state=$fault?'故障':($used?'已使用':(isset($row['relid'])?'空闲':'未知'));
                if (!$device && $used) $device=($row['type']??'设备').' #'.(($row['relid']??0)?:$row['intranet_id']);
                $note=$fault && !empty($row['fault_cause']) ? $row['fault_cause'] : ($row['remarks']??'');
                $result[]=[
                    'ip'=>$ip,'segment'=>mb_substr($row['ipsection']??$group['ipsection']??'',0,120),
                    'room'=>mb_substr($group['housename']??'',0,100),'device'=>mb_substr($device,0,160),
                    'vlan'=>mb_substr((string)(($row['vlanid']??'')?:($group['vlan']??'')),0,40),
                    'state'=>$state,'note'=>mb_substr($note,0,255)
                ];
            }
        }
        return $result;
    }
}
