<?php
namespace addon\six_resource\logic;

use InvalidArgumentException as Invalid;

/** One-sheet XLSX exchange. All exported values are text, including formula-looking values. */
final class Workbook
{
    private const BASE='http://schemas.openxmlformats.org/';
    private static function xml($s): string
    {
        return htmlspecialchars((string)$s, ENT_XML1|ENT_SUBSTITUTE|ENT_DISALLOWED, 'UTF-8');
    }
    private static function col(int $n): string
    {
        $s='';
        do { $s=chr(65+$n%26).$s; $n=intdiv($n,26)-1; } while ($n>=0);
        return $s;
    }
    private static function cell(int $column,int $row,$value): string
    {
        $ref=self::col($column).$row;
        return '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml($value).'</t></is></c>';
    }
    private static function zipStart(): array
    {
        $path=tempnam(sys_get_temp_dir(),'sres');
        if ($path===false) throw new Invalid('无法生成 Excel 临时文件');
        $zip=new \ZipArchive();
        if ($zip->open($path,\ZipArchive::OVERWRITE)!==true) {
            unlink($path);throw new Invalid('无法生成 Excel 文件');
        }
        return [$zip,$path];
    }
    public static function write(array $columns,array $rows): string
    {
        if (!$columns || count($columns)>40 || count($rows)>20000) throw new Invalid('Excel 列或记录数量超限');
        [$zip,$path]=self::zipStart();
        try {
            $ss=self::BASE.'spreadsheetml/2006/main';
            $rel=self::BASE.'package/2006/relationships';
            $doc=self::BASE.'officeDocument/2006/relationships';
            $sheet='<worksheet xmlns="'.$ss.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" state="frozen"/></sheetView></sheetViews><sheetData>';
            $n=1;
            $valuesByRow=[array_values($columns)];
            foreach ($rows as $row) {
                $values=[];
                foreach ($columns as $key=>$label) $values[]=$row[$key]??'';
                $valuesByRow[]=$values;
            }
            foreach ($valuesByRow as $values) {
                $sheet.='<row r="'.$n.'">';
                foreach ($values as $i=>$v) $sheet.=self::cell($i,$n,$v);
                $sheet.='</row>';$n++;
            }
            $sheet.='</sheetData><autoFilter ref="A1:'.self::col(count($columns)-1).($n-1).'"/></worksheet>';
            $types='<Types xmlns="'.self::BASE.'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';
            $zip->addFromString('[Content_Types].xml',$types);
            $zip->addFromString('_rels/.rels','<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$doc.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$doc.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml','<workbook xmlns="'.$ss.'" xmlns:r="'.$doc.'"><sheets><sheet name="资源台账" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            if (!$zip->close()) throw new Invalid('Excel 文件写入失败');
            $bytes=file_get_contents($path);
            if ($bytes===false) throw new Invalid('Excel 文件读取失败');
            return $bytes;
        } finally {
            if (is_file($path)) unlink($path);
        }
    }
    private static function document(string $xml): \DOMDocument
    {
        $doc=new \DOMDocument();
        $old=libxml_use_internal_errors(true);
        try {
            if (!$doc->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT)) throw new Invalid('Excel 文件格式有误');
            return $doc;
        } finally {libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    private static function cellValue(\DOMElement $cell,array $shared): string
    {
        foreach ($cell->childNodes as $child) if ($child->localName==='f') throw new Invalid('Excel 中不能包含公式');
        $type=$cell->getAttribute('t');
        if ($type==='e') throw new Invalid('Excel 中不能包含错误单元格');
        if ($type==='s') {
            $v='';foreach ($cell->childNodes as $child) if ($child->localName==='v') $v=$child->textContent;
            if (!ctype_digit($v) || !isset($shared[(int)$v])) throw new Invalid('Excel 文本索引无效');
            return $shared[(int)$v];
        }
        if ($type==='inlineStr') {
            $result='';
            foreach ($cell->getElementsByTagNameNS('*','t') as $t) $result.=$t->textContent;
            return $result;
        }
        if ($type!=='' && $type!=='n' && $type!=='str' && $type!=='b') throw new Invalid('Excel 单元格类型不支持');
        foreach ($cell->childNodes as $child) if ($child->localName==='v') return $child->textContent;
        return '';
    }
    private static function index(string $ref): int
    {
        if (!preg_match('/^([A-Z]{1,2})[1-9][0-9]*$/D',$ref,$m)) throw new Invalid('Excel 单元格位置无效');
        $n=0;foreach (str_split($m[1]) as $letter) $n=$n*26+ord($letter)-64;
        return $n-1;
    }
    public static function read(array $columns,string $binary): array
    {
        if (!$columns || count($columns)>40 || strlen($binary)>8*1024*1024) throw new Invalid('Excel 文件过大或列信息为空');
        [$zip,$path]=self::zipStart();$zip->close();
        try {
            file_put_contents($path,$binary);
            if ($zip->open($path)!==true) throw new Invalid('请上传有效的 .xlsx 文件');
            try {
                if ($zip->numFiles>100 || ($zip->statName('xl/worksheets/sheet1.xml')['size']??0)>5*1024*1024) throw new Invalid('Excel 内容过大');
                $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
                if ($sheet===false) throw new Invalid('请上传单工作表 Excel 文件');
                if (($zip->statName('xl/sharedStrings.xml')['size']??0)>2097152) throw new Invalid('Excel 文本过大');
                $shared=[];$strings=$zip->getFromName('xl/sharedStrings.xml');
                if ($strings!==false) {
                    if (strlen($strings)>2*1024*1024) throw new Invalid('Excel 文本过大');
                    $sdoc=self::document($strings);
                    foreach ($sdoc->getElementsByTagNameNS('*','si') as $si) {
                        $text='';foreach ($si->getElementsByTagNameNS('*','t') as $t) $text.=$t->textContent;
                        $shared[]=$text;
                    }
                }
                $doc=self::document($sheet);
                $list=[];$position=0;
                foreach ($doc->getElementsByTagNameNS('*','row') as $row) {
                    $position++;if ($position>2001) throw new Invalid('Excel 最多导入 2000 条');
                    $values=[];
                    foreach ($row->childNodes as $cell) {
                        if (!$cell instanceof \DOMElement || $cell->localName!=='c') continue;
                        try {$index=self::index($cell->getAttribute('r'));$values[$index]=self::cellValue($cell,$shared);}
                        catch (Invalid $e) {throw new Invalid('第 '.$position.' 行：'.$e->getMessage());}
                    }
                    if ($position===1) {
                        foreach (array_values($columns) as $i=>$heading) if (($values[$i]??'')!==$heading) throw new Invalid('表头不匹配，请下载当前模板');
                        if (count($values)!==count($columns)) throw new Invalid('表头列数不匹配');
                        continue;
                    }
                    $data=[];$empty=true;
                    foreach (array_keys($columns) as $i=>$key) {
                        $v=trim((string)($values[$i]??''));if ($v!=='')$empty=false;$data[$key]=$v;
                    }
                    if ($empty) continue;
                    if (count($values)>count($columns)) throw new Invalid('第 '.$position.' 行列数超过模板');
                    $data['_row']=$position;$list[]=$data;
                }
                if ($position===0) throw new Invalid('Excel 缺少表头');
                return $list;
            } finally {$zip->close();}
        } finally {if (is_file($path)) unlink($path);}
    }
}
