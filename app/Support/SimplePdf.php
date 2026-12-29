<?php
namespace App\Support;

/** Compact paginated PDF, using the standard PDF Helvetica font (no remote dependency). */
class SimplePdf {
    public static function build(string $title,array $lines): string {
        $wrapped=[];
        foreach ($lines as $line) {
            $line=preg_replace('/[\r\n\x00-\x1F]/u',' ',$line)??'';
            while (mb_strlen($line)>82) {
                $head=mb_substr($line,0,82);
                $break=mb_strrpos($head,' ');
                if ($break===false || $break<15) $break=82;
                $wrapped[]=mb_substr($line,0,$break);
                $line=ltrim(mb_substr($line,$break));
            }
            $wrapped[]=$line;
        }
        $pages=array_chunk($wrapped,44);
        if (!$pages) $pages=[[]];
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        $kids=[];
        foreach ($pages as $i=>$page) {
            $pid=4+$i*2;$cid=$pid+1;$kids[]="$pid 0 R";
            $stream="0.05 0.15 0.28 rg\nBT /F1 19 Tf 45 800 Td (".self::escape($title).") Tj ET\n";
            $stream.="0.4 0.5 0.6 RG 45 785 m 550 785 l S\n";
            $stream.="0.1 0.15 0.22 rg\nBT /F1 10 Tf 45 765 Td 15 TL\n";
            foreach($page as $line) $stream.="(".self::escape($line).") Tj T*\n";
            $stream.="ET\nBT /F1 9 Tf 45 45 Td (NetPulse | ".($i+1)."/".count($pages).") Tj ET\n";
            $objects[$pid]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents $cid 0 R >>";
            $objects[$cid]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
        foreach($objects as $id=>$obj){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}
        $xref=strlen($pdf);$count=count($objects)+1;$pdf.="xref\n0 $count\n0000000000 65535 f \n";
        for($i=1;$i<$count;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        return $pdf."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
    private static function escape(string $text): string {
        $text=preg_replace('/[\r\n\x00-\x1F]/u',' ',$text)??'';
        $text=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text)?:'';
        return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$text);
    }
}
