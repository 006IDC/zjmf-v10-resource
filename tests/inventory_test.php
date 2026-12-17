<?php
use addon\six_resource\logic\{Dcim,Inventory,Vault};
$dir=getenv('SIX_PACKAGE_ROOT')?:__DIR__.'/../public/plugins/addon/six_resource';
foreach (['Dcim','Inventory','Vault'] as $file) require $dir.'/logic/'.$file.'.php';
function verify($v) { if (!$v) throw new Exception('assertion failed'); }
function reject(callable $fn) {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new Exception('expected rejection');
}
putenv('SIX_RESOURCE_KEY='.bin2hex(random_bytes(20)));
$v=['password'=>bin2hex(random_bytes(22))];
verify(Vault::open(Vault::seal($v))===$v);
verify(Dcim::address('https://example.org:8443/dcim/')==='https://example.org:8443/dcim');
foreach (['http://example.org','https://user:pass@example.org','https://example.org/?a=x'] as $url) reject(static function () use ($url) { return Dcim::address($url); });
$sample=static function ($action,$p) {
    if ($action==='ipsListing') return ['listing'=>[['id'=>3,'housename'=>'上海','vlan'=>10]],'sum'=>1];
    verify($action==='ipListing' && $p['ipsid']===3);
    $i=$p['page'];
    return ['listing'=>[['id'=>$i,'ipaddress'=>'192.0.2.'.$i,'relid'=>$i===1?55:0,'fault'=>$i===3?'true':'false']],'sum'=>'3'];
};
$ips=Dcim::inventory($sample);
verify(array_column($ips,'state')===['已使用','空闲','故障'] && $ips[0]['vlan']==='10');
reject(static function () { return Dcim::inventory(static function () { return ['listing'=>[],'sum'=>1]; }); });
reject(static function () { return Dcim::inventory(static function () { return ['listing'=>[['id'=>1]],'sum'=>2]; }); });
$p=['kind'=>'vlan','name'=>'测试','room'=>'A','state'=>'预留'];
verify(Inventory::item($p+['vlan'=>4094])['vlan']==='4094');
foreach (['','1.1',-1,0,4095] as $n) reject(static function () use ($p,$n) { return Inventory::item($p+['vlan'=>$n]); });
reject(static function () { return Inventory::item(['kind'=>'ip']); });
echo "PASS IP pagination, incomplete response, state, vault, HTTPS, VLAN, read-only IP\n";
