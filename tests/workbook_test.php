<?php
$root=getenv('SIX_PACKAGE_ROOT')?:__DIR__.'/../public/plugins/addon/six_resource';
$source=is_file($root.'/logic/Workbook.php')?$root.'/logic/Workbook.php':__DIR__.'/Workbook.php';
require $source;
use addon\six_resource\logic\Workbook;
$cols=['ip'=>'IP 地址','room'=>'机房','note'=>'备注'];
$rows=[['ip'=>'192.0.2.10','room'=>'泉州','note'=>'=1+1'],['ip'=>'198.51.100.5','room'=>'厦门','note'=>'中文 & <特殊>']];
$bytes=Workbook::write($cols,$rows);
if (substr($bytes,0,2)!=='PK') throw new Exception('not zip');
$back=Workbook::read($cols,$bytes);
foreach($rows as $i=>$row)foreach($row as $k=>$v)if($back[$i][$k]!==$v)throw new Exception('round trip');
$z=new ZipArchive();$file=tempnam(sys_get_temp_dir(),'sx');file_put_contents($file,$bytes);$z->open($file);
$xml=$z->getFromName('xl/worksheets/sheet1.xml');
if(strpos($xml,'<f>')!==false)throw new Exception('formula written');
$z->addFromString('xl/worksheets/sheet1.xml',str_replace('IP 地址','错误表头',$xml));$z->close();
try{Workbook::read($cols,file_get_contents($file));throw new Exception('accepted invalid header');}catch(InvalidArgumentException $e){}
unlink($file);
try{Workbook::read($cols,'bad');throw new Exception('accepted invalid zip');}catch(InvalidArgumentException $e){}
echo "PASS XLSX roundtrip, Chinese, formula text, header rejection, invalid zip\n";
