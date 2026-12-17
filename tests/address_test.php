<?php
use addon\six_resource\logic\Address;
$dir=getenv('SIX_PACKAGE_ROOT')?:__DIR__.'/../public/plugins/addon/six_resource';
require $dir.'/logic/Address.php';
function ensure($ok) { if (!$ok) throw new Exception('unexpected IP result'); }
$ips=Address::expand('203.0.113.0/24');
ensure(count($ips)===254 && reset($ips)==='203.0.113.1' && end($ips)==='203.0.113.254');
ensure(Address::expand('192.0.2.6/31')===['192.0.2.6','192.0.2.7']);
ensure(Address::expand('192.0.2.1/32')===['192.0.2.1']);
ensure(Address::normalize('2001:db8:0:0:0::1')==='2001:db8::1');
foreach ([static function () { return Address::expand('10.0.0.1/24'); },static function () { return Address::expand('10.0.0.0/8'); },
    static function () { return Address::segment('192.0.2.8','192.0.2.0/30'); },static function () { return Address::normalize('not-an-ip'); }] as $invalid) {
    try { $invalid(); throw new Exception('invalid IP accepted'); } catch (InvalidArgumentException $ok) {}
}
echo "PASS standalone IPv4 ranges, IPv6 normalization, mismatched network rejection\n";
