// クレジットの支払の状態の色と印（credit-16 の「0. 全体で共通にすること」）。
// 一覧・顧客詳細・今月の支払確認で同じ色・同じ印を使うため、ここだけで決める。
//   緑＝済／黄＝今月の未確認／赤＝遅れ／青＝約束の日（支払予定日）の前
//   ✎＝メモあり／賞＝ボーナス月／残 ¥◯＝一部入金の残り

export const PAY_TONES = {
    paid: { label: '済', cell: 'bg-green-50 text-brand-text-muted', swatch: 'bg-green-50 border-green-200' },
    due: { label: '今月の未確認', cell: 'bg-amber-100 font-semibold', swatch: 'bg-amber-100 border-amber-300' },
    late: { label: '遅れ', cell: 'bg-red-100 text-red-800 font-semibold', swatch: 'bg-red-100 border-red-300' },
    promised: { label: '約束の日の前', cell: 'bg-sky-100 text-sky-900 font-semibold', swatch: 'bg-sky-100 border-sky-300' },
};

/**
 * 1回分の状態。cell は payState（is_paid・is_late・promised_on・status・remaining…）を持つもの。
 * needsCheck：自社・現金の分か（信販会社の分は月が過ぎると済とみなし、遅れは出さない）。
 * 返り値：'paid' | 'late' | 'promised' | 'due' | ''（これから）
 */
export function payTone(cell, month, thisMonth, needsCheck = true) {
    if (!cell) return '';
    if (cell.is_paid) return 'paid';
    if (!needsCheck) return month < thisMonth ? 'paid' : '';
    if (cell.is_late) return 'late';
    if (cell.promised_on) return 'promised';
    if (month < thisMonth) return 'late';
    if (month === thisMonth) return 'due';
    return '';
}

export const payToneClass = (tone) => PAY_TONES[tone]?.cell ?? '';

// いくつかの回をまとめた行（お客様の行など）：遅れ ＞ 約束の日の前 ＞ 今月の未確認 ＞ すべて済
export function mergeTones(tones) {
    const list = tones.filter((t) => t !== null && t !== undefined);
    for (const t of ['late', 'promised', 'due']) if (list.includes(t)) return t;
    return list.length && list.every((t) => t === 'paid') ? 'paid' : '';
}

/** その月が契約のボーナス月か（credit-24） */
export const isBonusMonth = (contract, month) =>
    !!contract?.bonus_amount && (contract.bonus_months || []).includes(Number(String(month).slice(5, 7)));

export const memoTitle = (cell) =>
    [cell?.promised_on ? `支払予定日 ${cell.promised_on}` : '', cell?.memo || ''].filter(Boolean).join('\n');
