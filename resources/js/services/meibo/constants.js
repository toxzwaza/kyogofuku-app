// 名簿（成人式 DM 名簿）の画面で使う定数と小さな関数。

/** DM 状態。並びは画面の表示順 */
export const DM_STATUSES = ['送付可', '未達', '停止'];

/** DM 状態 → UiBadge の variant */
export const DM_STATUS_VARIANT = {
    送付可: 'success',
    未達: 'warning',
    停止: 'danger',
};

/** DM 状態の説明（状態変更ダイアログで使う） */
export const DM_STATUS_HINT = {
    送付可: 'DM を送ってよい',
    未達: '宛先不明などで返送された',
    停止: 'ご本人・ご家族から送付停止の依頼があった',
};

/** 1 ページの件数 */
export const PAGE_SIZE = 50;

/** R11 成人名簿（2026-11-23 統合方針）の出所コード */
export const R11_SOURCE_CODE = 'G_R11';

/** R11 成人顧客妹（meibo:import-r11-imouto で足す）の出所コード */
export const R11_IMOUTO_SOURCE_CODE = 'H_R11妹';

/**
 * 出所コード → 画面・CSV で見せる短い名前（2026-12-06 村上さん決定）。
 * サーバーの MeiboPerson::SOURCE_NAMES と同じ表にする（MeiboSourceNamesTest で突き合わせている）。
 * 元のファイル：A＝H21〜H25 現小の .xls／B＝市単位／C＝R12〜R16 成人女性／D＝令和12〜15年成人 納品／
 * E＝令和5〜15年 年度別シート分け／F＝ガルミ 名簿／G_R11＝R11成人名簿.csv／H_R11妹＝11年成人顧客妹。
 * 年度はこのコードでは分からないので「成人式年」の列で見る
 */
export const SOURCE_NAMES = {
    A_旧: '小学生名簿',
    B_市単位: '市単位',
    C_R系: '成人女性',
    D_納品: '納品',
    E_年度別: '年度別',
    F_ガルミ: 'ガルミ',
    G_R11: 'R11成人名簿',
    H_R11妹: 'R11妹',
};

/** 西暦の成人式年 → 「令和N年」 */
export const wareki = (year) => (year ? `令和${Number(year) - 2018}年` : '');

/** 成人式年の選択肢ラベル「令和11年（2029）」 */
export const yearLabel = (year) => (year ? `${wareki(year)}（${year}）` : '');

/**
 * 統合元版（"B_市単位/D_納品/G_R11" のような「/」区切り）を配列にする（半角の空白は除く・重なりは 1 つ）。
 * 大文字小文字はそのまま比べる（サーバーの MeiboPerson::parseSources と同じ）
 */
export const parseSources = (sourceVersions) => [
    ...new Set(
        String(sourceVersions || '')
            .replace(/ /g, '')
            .split('/')
            .filter(Boolean),
    ),
];

/** 出所コード 1 つ → 短い名前。知らないコードはコードのまま */
export const sourceName = (code) => SOURCE_NAMES[code] || code;

/** 出所の絞り込みで「出所なし」を表す値（サーバーの MeiboQuery::SOURCE_NONE と同じ） */
export const SOURCE_NONE = 'none';

/**
 * 名簿一覧の「出所」の選択肢：すべて／各出所（SOURCE_NAMES の名前）／出所なし。値は出所コード（画面には名前だけ出す）
 */
export const sourceFilterOptions = () => [
    { value: '', label: 'すべて' },
    ...Object.entries(SOURCE_NAMES).map(([value, label]) => ({ value, label })),
    { value: SOURCE_NONE, label: '出所なし' },
];

/**
 * 出所の絞り込みの値 → 画面に出す名前。前からのリンクの値（r11＝R11成人名簿・other＝R11 以外）も受ける
 */
export const sourceFilterLabel = (value) => {
    if (!value) return '';
    if (value === SOURCE_NONE) return '出所なし';
    if (value === 'r11') return SOURCE_NAMES[R11_SOURCE_CODE];
    if (value === 'other') return 'R11 以外';
    return sourceName(value);
};

/** 出所の絞り込みに合うか（サーバーの MeiboQuery::filtered と同じ判定。ダミーのデータで使う） */
export const matchesSourceFilter = (sourceVersions, value) => {
    if (!value) return true;
    const codes = parseSources(sourceVersions);
    if (value === SOURCE_NONE) return codes.length === 0;
    if (value === 'r11') return codes.includes(R11_SOURCE_CODE);
    if (value === 'other') return !codes.includes(R11_SOURCE_CODE);
    return codes.includes(value);
};

/** 統合元版に R11 成人名簿（G_R11）を含むか */
export const hasR11 = (sourceVersions) => parseSources(sourceVersions).includes(R11_SOURCE_CODE);

/** 数値を 3 桁区切りに */
export const num = (n) => Number(n || 0).toLocaleString('ja-JP');

/** ラベル発行テンプレートの初期値（差出人は会社の住所。岡山は画面で入力して保存する） */
export const DEFAULT_LABEL_FORM = {
    addressee: 'self',
    with_family: true,
    tantou: '',
    sender_zip: '918-8015',
    sender_address: '福井県福井市花堂南1-2-1',
    sender_company: '(株)京呉服　平田',
};

/**
 * 名簿のラベル（浴衣きっかけ・R11成人顧客妹など）の色。サーバーの MeiboLabel::COLORS と同じ並び。
 * 点の色だけを使い、地は中立の色にする（明るい・暗いどちらの画面でも読めるように）
 */
export const LABEL_COLORS = {
    gray: '#8a8f98',
    red: '#d64545',
    orange: '#e07b2f',
    amber: '#d9a21b',
    green: '#3f9e5a',
    teal: '#2a9d8f',
    blue: '#3b7dd8',
    indigo: '#5a5fd6',
    purple: '#8e4ec6',
    pink: '#d94f8c',
};
export const LABEL_COLOR_NAMES = Object.keys(LABEL_COLORS);
export const labelColor = (c) => LABEL_COLORS[c] || LABEL_COLORS.gray;
