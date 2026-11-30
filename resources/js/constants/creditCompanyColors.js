/**
 * クレジットの支払方法（信販会社）ごとの色（credit-9）
 *
 * - 色はここだけで決める。正式な色が届いたら、この表の値だけを差し替える（今は仮の色）
 * - 使う場所は「名前の前の小さな印」と「顧客詳細の列の上の帯」だけ。
 *   表のセルの背景は状態（済・今月・遅れ・予定日待ち）の色に使うので、会社の色は塗らない
 * - キーは credit_companies.name（初期データの名前）。ない名前は灰色
 */
export const CREDIT_COMPANY_COLORS = {
    '自社': '#c0392b',
    '現金': '#8e6e3c',
    'セディナ': '#2e86c1',
    'JACCS': '#27ae60',
    '日専連': '#8e44ad',
    '日専連カード': '#b07cc6',
    'Nクレジット（旧ヤマトクレジット）': '#e67e22',
    '山陰': '#16a085',
    'トワライズ': '#d4ac0d',
    'CBS': '#5d6d7e',
    'ABCキャピタル': '#c2185b',
};

export const CREDIT_COMPANY_FALLBACK_COLOR = '#9ca3af';

export const creditCompanyColor = (name) => CREDIT_COMPANY_COLORS[name] || CREDIT_COMPANY_FALLBACK_COLOR;

/** 画面で見せる短い名前（長い正式名だけ縮める） */
export const creditCompanyShortName = (name) => {
    if (!name) return '（未定）';
    return name.replace(/（旧.*?）$/, '');
};
