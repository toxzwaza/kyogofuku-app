/**
 * クレジットの支払方法（信販会社）ごとの色（credit-9）
 *
 * - 色はここだけで決める。正式な色が届いたら、この表の値だけを差し替える（今は仮の色）
 * - 使う場所は「名前の前の小さな印」と「顧客詳細の列の上の帯」だけ。
 *   表のセルの背景は状態（済・今月・遅れ・予定日待ち）の色に使うので、会社の色は塗らない
 * - キーは credit_companies.name（初期データの名前）。ない名前は薄い灰色
 */
export const CREDIT_COMPANY_COLORS = {
    // 状態の色（緑＝済・黄＝今月・赤＝遅れ・青＝予定日待ち）と見分けやすいよう、紫・茶・紺・灰の系統だけを使う
    '自社': '#6b3fa0',        // 紫
    '現金': '#8b5a2b',        // 茶
    'セディナ': '#1f2f5c',    // 紺
    'JACCS': '#2f4858',       // 墨（青みの灰）
    '日専連': '#a0527a',      // 梅
    '日専連カード': '#c9a0c9', // 藤
    'Nクレジット（旧ヤマトクレジット）': '#7a6a8a', // 灰紫
    '山陰': '#3d3d6b',        // 藍紫
    'トワライズ': '#b08968',  // 砂
    'CBS': '#6b7280',         // 灰
    'ABCキャピタル': '#5b2a5e', // 茄子
};

export const CREDIT_COMPANY_FALLBACK_COLOR = '#d1d5db';

export const creditCompanyColor = (name) => CREDIT_COMPANY_COLORS[name] || CREDIT_COMPANY_FALLBACK_COLOR;

/** 画面で見せる短い名前（長い正式名だけ縮める） */
export const creditCompanyShortName = (name) => {
    if (!name) return '（未定）';
    return name.replace(/（旧.*?）$/, '');
};
