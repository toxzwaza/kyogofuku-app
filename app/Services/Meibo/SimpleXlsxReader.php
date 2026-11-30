<?php

namespace App\Services\Meibo;

/**
 * xlsx の 1 枚目のシートを、見出し行つきの文字列の表として読む（PhpSpreadsheet を入れずに済ませる小さな読み取り）。
 *
 * 外から来たファイルを読むので：
 *  - 中身の大きさを先に確かめる（展開して大きくなりすぎるファイルは読まない）
 *  - XML は外部の参照を読まない（LIBXML_NONET。DTD は受けない）
 *  - 数式は計算しない（保存された値だけを読む）
 *
 * Excel のふりがな（<rPh>。入力したときの読み）は値に混ぜず、別に返す（read() の $phonetic）。
 */
class SimpleXlsxReader
{
    /** 展開後の上限（シート・共有文字列それぞれ） */
    private const MAX_BYTES = 20 * 1024 * 1024;

    /**
     * @param  array<int, array<int, string>>|null  $phonetic  ふりがなのあるセルの読み（行番号 → 列番号 → 読み）
     * @return array<int, array<int, string>>  行番号（1 始まり。Excel の行番号のまま）→ 列番号（0 始まり）→ 値
     */
    public static function read(string $path, ?array &$phonetic = null): array
    {
        $phonetic = [];
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('PHP の zip 拡張がないため xlsx を読めません。CSV にしてから渡してください');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('xlsx を開けません');
        }
        try {
            $sheetPath = self::firstSheetPath($zip);
            $shared = self::sharedStrings($zip);
            $xml = self::entry($zip, $sheetPath);
        } finally {
            $zip->close();
        }

        $doc = self::parse($xml);
        $rows = [];
        foreach ($doc->sheetData->row ?? [] as $row) {
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                if (! preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
                    continue;
                }
                $col = self::colIndex($m[1]);
                $r = (int) $m[2];
                $type = (string) $c['t'];
                $ph = '';
                if ($type === 's') {
                    [$v, $ph] = $shared[(int) $c->v] ?? ['', ''];
                } elseif ($type === 'inlineStr') {
                    [$v, $ph] = [self::text($c->is), self::reading($c->is)];
                } else {
                    $v = isset($c->v) ? (string) $c->v : '';
                }
                if ($v !== '') {
                    $rows[$r][$col] = $v;
                }
                if ($ph !== '') {
                    $phonetic[$r][$col] = $ph;
                }
            }
        }
        ksort($rows);

        return $rows;
    }

    private static function firstSheetPath(\ZipArchive $zip): string
    {
        $wb = self::parse(self::entry($zip, 'xl/workbook.xml'));
        $rels = self::parse(self::entry($zip, 'xl/_rels/workbook.xml.rels'));
        $first = $wb->sheets->sheet[0] ?? null;
        if (! $first) {
            throw new \RuntimeException('xlsx にシートがありません');
        }
        $rid = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach ($rels->Relationship as $rel) {
            if ((string) $rel['Id'] === $rid) {
                $target = ltrim((string) $rel['Target'], '/');
                $target = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                // ../ などでフォルダの外を指していたら読まない
                if (str_contains($target, '..')) {
                    break;
                }

                return $target;
            }
        }

        throw new \RuntimeException('xlsx のシートの場所が分かりません');
    }

    private static function sharedStrings(\ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $doc = self::parse(self::entry($zip, 'xl/sharedStrings.xml'));
        $out = [];
        foreach ($doc->si as $si) {
            $out[] = [self::text($si), self::reading($si)];
        }

        return $out;
    }

    /** 文字（<t> と、書式つきの <r><t>）。ふりがな（<rPh>）は入れない */
    private static function text(?\SimpleXMLElement $e): string
    {
        if (! $e) {
            return '';
        }
        $s = isset($e->t) ? (string) $e->t : '';
        foreach ($e->r ?? [] as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    /**
     * ふりがなを当てた読み：ふりがなのある字はふりがなに、無い字（かな・記号など）はそのまま。空白は除く。
     * ふりがなが 1 つも無ければ ''
     */
    private static function reading(?\SimpleXMLElement $e): string
    {
        if (! $e || ! isset($e->rPh)) {
            return '';
        }
        $chars = mb_str_split(self::text($e));
        $runs = [];
        foreach ($e->rPh as $ph) {
            $runs[(int) $ph['sb']] = [(int) $ph['eb'], (string) $ph->t];
        }
        $out = '';
        for ($i = 0, $n = count($chars); $i < $n;) {
            if (isset($runs[$i]) && $runs[$i][0] > $i) {
                $out .= $runs[$i][1];
                $i = $runs[$i][0];

                continue;
            }
            $out .= $chars[$i];
            $i++;
        }

        return preg_replace('/[\s　]+/u', '', $out);
    }

    private static function entry(\ZipArchive $zip, string $name): string
    {
        $st = $zip->statName($name);
        if ($st === false) {
            throw new \RuntimeException("xlsx に {$name} がありません");
        }
        if ($st['size'] > self::MAX_BYTES) {
            throw new \RuntimeException("xlsx の {$name} が大きすぎます");
        }
        $s = $zip->getFromName($name);
        if ($s === false) {
            throw new \RuntimeException("xlsx の {$name} を読めません");
        }

        return $s;
    }

    private static function parse(string $xml): \SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new \RuntimeException('xlsx に読めない形の XML があります');
        }
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            throw new \RuntimeException('xlsx の中身を読めません');
        }

        return $doc;
    }

    private static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
