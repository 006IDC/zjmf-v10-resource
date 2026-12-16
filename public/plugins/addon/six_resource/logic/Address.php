<?php
namespace addon\six_resource\logic;

use InvalidArgumentException as Invalid;

final class Address
{
    public static function normalize(string $ip): string
    {
        if (!filter_var($ip,FILTER_VALIDATE_IP)) throw new Invalid('请填写有效的 IP 地址');
        return inet_ntop(inet_pton($ip));
    }

    public static function range(string $cidr): array
    {
        if (!preg_match('~^([0-9.]+)/([0-9]{1,2})$~D',$cidr,$m) ||
            !filter_var($m[1],FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) || (int)$m[2]>32) {
            throw new Invalid('请使用 IPv4 网段，例如 192.0.2.0/24');
        }
        $prefix=(int)$m[2];
        $size=1<<(32-$prefix);
        $start=ip2long($m[1]);
        if ($start%$size!==0) throw new Invalid('请填写网段起始地址 '.long2ip($start-$start%$size).'/'.$prefix);
        return [$start,$start+$size-1,$prefix];
    }

    public static function expand(string $cidr): array
    {
        [$first,$last,$prefix]=self::range($cidr);
        if ($prefix<20) throw new Invalid('单次生成支持 /20 至 /32，请分段录入');
        if ($prefix<=30) { $first++; $last--; }
        return array_map('long2ip',range($first,$last));
    }

    public static function segment(string $ip,string $cidr): string
    {
        if ($cidr==='') return '';
        [$first,$last,$prefix]=self::range($cidr);
        $num=ip2long($ip);
        if ($num===false || $num<$first || $num>$last) throw new Invalid('IP 地址不属于指定网段');
        return long2ip($first).'/'.$prefix;
    }
}
