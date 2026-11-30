<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * クレジットの支払予定（各回の年月と金額）の作り方。
 * 契約登録・「支払予定を作り直す」・支払シミュレーションで同じ計算を使う。
 *
 * - 回数（count）＝毎月の支払の回数。開始月から1か月ずつ並べる
 * - 各回の金額＝月額（初回だけ別額も可）
 * - ボーナス月（例 7月・12月）に当たる回は、その回の金額にボーナス時の加算額を足す
 */
class CreditSchedule
{
    /**
     * ボーナス月の入力（[7, 12]・"7,12"・["7","12"] など）を 1〜12 の重複のない昇順の配列にそろえる。
     *
     * @return int[]
     */
    public static function normalizeBonusMonths($value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $value = preg_split('/[\s,、・]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        }
        $months = [];
        foreach ((array) $value as $m) {
            if (is_numeric($m) && (int) $m >= 1 && (int) $m <= 12) {
                $months[(int) $m] = true;
            }
        }
        $months = array_keys($months);
        sort($months);

        return $months;
    }

    /**
     * 支払予定を作る。
     *
     * @param  int[]  $bonusMonths
     * @return array<int, array{due_month: string, amount: int, is_bonus: bool}>
     */
    public static function build(
        string $startMonth,
        int $count,
        int $monthlyAmount,
        ?int $firstAmount = null,
        array $bonusMonths = [],
        ?int $bonusAmount = null,
    ): array {
        $bonusMonths = self::normalizeBonusMonths($bonusMonths);
        $bonus = ($bonusAmount ?? 0) > 0 ? (int) $bonusAmount : 0;
        $start = self::month($startMonth);

        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $month = $start->copy()->addMonthsNoOverflow($i);
            $isBonus = $bonus > 0 && in_array($month->month, $bonusMonths, true);
            $base = ($i === 0 && $firstAmount !== null) ? $firstAmount : $monthlyAmount;
            $rows[] = [
                'due_month' => $month->toDateString(),
                'amount' => $base + ($isBonus ? $bonus : 0),
                'is_bonus' => $isBonus,
            ];
        }

        return $rows;
    }

    /** 予定の中でボーナス月に当たる回の数 */
    public static function bonusTimes(string $startMonth, int $count, array $bonusMonths): int
    {
        $bonusMonths = self::normalizeBonusMonths($bonusMonths);
        if (! $bonusMonths) {
            return 0;
        }
        $start = self::month($startMonth);
        $n = 0;
        for ($i = 0; $i < $count; $i++) {
            if (in_array($start->copy()->addMonthsNoOverflow($i)->month, $bonusMonths, true)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * 支払総額（元金＋手数料）から月額を割り出す。
     * ボーナス月の加算分を先に引き、残りを回数で割る。割り切れない端数は初回に足す。
     *
     * @return array{monthly_amount: int, first_amount: ?int, bonus_times: int}|null 加算分だけで総額を超えるときは null
     */
    public static function splitTotal(int $total, string $startMonth, int $count, array $bonusMonths = [], ?int $bonusAmount = null): ?array
    {
        $bonus = ($bonusAmount ?? 0) > 0 ? (int) $bonusAmount : 0;
        $times = $bonus > 0 ? self::bonusTimes($startMonth, $count, $bonusMonths) : 0;
        $rest = $total - $times * $bonus;
        if ($count <= 0 || $rest < 0) {
            return null;
        }
        $monthly = intdiv($rest, $count);
        $remainder = $rest - $monthly * $count;

        return [
            'monthly_amount' => $monthly,
            'first_amount' => $remainder > 0 ? $monthly + $remainder : null,
            'bonus_times' => $times,
        ];
    }

    private static function month(string $value): Carbon
    {
        // "2026-12" も "2026-12-01" も受け付ける
        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            $value .= '-01';
        }

        return Carbon::parse($value)->startOfMonth();
    }
}
