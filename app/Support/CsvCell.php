<?php

namespace App\Support;

/**
 * CSV の 1 マスの共通処理（顧客一覧・名簿の CSV 出力で使う）。
 */
final class CsvCell
{
    /**
     * Excel で開いたときに数式として実行されないよう、先頭が = + - @（とタブ・改行）の値には ' を付ける。
     */
    public static function escapeFormula(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'" . $value
            : $value;
    }
}
