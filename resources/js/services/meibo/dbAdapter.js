/**
 * 名簿のデータ（本物）。この kyogofuku-app の DB の meibo_* の表を、MeiboController のルート
 * （/admin/meibo/data/...。ログインのセッション・CSRF つき）から読む・書く。別の API サーバーは無い。
 * 関数の形は dummyAdapter.js と同じ。使うのは MEIBO_DATA_SOURCE=db のとき。
 */
import axios from 'axios';

const BASE = '/admin/meibo/data';
const clean = (params) => Object.fromEntries(
    Object.entries(params || {}).filter(([, v]) => v !== '' && v != null),
);
// サーバーのエラー文（422 の最初の項目・409 など）を Error の文にする
const toError = (e) => {
    const d = e.response?.data;
    const first = d?.errors ? Object.values(d.errors).flat()[0] : null;
    const err = new Error(first || d?.message || e.message);
    // 409：同じ名前（name_taken）・一括の人数が変わった（count_changed）。サーバーの code を優先する
    if (e.response?.status === 409) err.code = d?.code || 'name_taken';
    // 404・422 などでサーバーが code（not_found・invalid_format など）を返したら、そのまま渡す
    else if (d?.code) err.code = d.code;
    err.data = d || null;
    if (e.response?.status === 404) err.message = first || '見つかりません';
    throw err;
};
// Content-Disposition のファイル名（filename*=UTF-8'' を優先）
export const fileNameOf = (cd) => {
    const s = String(cd || '');
    const star = s.match(/filename\*=UTF-8''([^;]+)/i);
    if (star) {
        try { return decodeURIComponent(star[1].trim()); } catch { /* 下の filename= を使う */ }
    }
    const plain = s.match(/filename="?([^";]+)"?/i);
    return plain ? plain[1].trim() : '';
};
const get = (url, params) => axios.get(BASE + url, { params: clean(params) }).then((r) => r.data).catch(toError);
const send = (method, url, body) => axios({ method, url: BASE + url, data: body }).then((r) => r.data).catch(toError);

export const dbAdapter = {
    isDummy: false,
    options: () => get('/options'),
    persons: (params) => get('/persons', params),
    personIds: (params) => get('/persons/ids', params),
    personsByIds: (ids, limit = 10) => get('/persons/by-ids', { ids: ids.slice(0, limit).join(',') }),
    // 選んだ人の件数・うち R11 の人数（全選択の 5 万件を URL に載せないよう POST）
    summary: (ids) => send('post', '/persons/summary', { ids }),
    person: (id) => get(`/persons/${id}`),
    // 統合ID（宛名ラベルの QR・手入力）で 1 人を探す → 一覧の 1 行。無ければ code: not_found、形違いは code: invalid_format
    // 番号を URL に載せないよう POST（読むだけで名簿は変えない）
    lookupByCode: (code) => send('post', '/persons/lookup', { code }),
    updateDM: (id, dmStatus, dmNote) => send('patch', `/persons/${id}`, { dm_status: dmStatus, dm_note: dmNote }),
    templates: () => get('/templates'),
    // 追加：同じ名前があれば 409 → code: 'name_taken'（画面で上書きの確認をしてから updateTemplate を呼ぶ）
    createTemplate: (t) => send('post', '/templates', t),
    // 編集（上書き）：ほかのテンプレートと同じ名前にすると 409
    updateTemplate: (id, t) => send('put', `/templates/${id}`, t),
    deleteTemplate: (id) => send('delete', `/templates/${id}`),
    // ラベルPDF：選んだ人の id と差出人・宛名などを POST。応答は PDF（件数は X-Label-Count）
    labels: async ({ ids = [], ...opts } = {}) => {
        try {
            const r = await axios.post(`${BASE}/labels`, { ids, ...opts }, { responseType: 'blob', timeout: 0 });
            return { blob: r.data, count: Number(r.headers['x-label-count'] ?? ids.length) };
        } catch (e) {
            // エラーの本文も blob で返るので、JSON に読み直してから文にする
            const data = e.response?.data;
            if (data instanceof Blob) {
                try { e.response.data = JSON.parse(await data.text()); } catch { e.response.data = null; }
            }
            return toError(e);
        }
    },
    // CSV：出力前の件数・CP932 に無い字を含む人の数（{ selected, count, unencodable }）
    exportPreview: (body) => send('post', '/export/preview', body),
    // CSV：選んだ人の id と列・宛名・文字コードを POST。応答は CSV（件数は X-Export-Count、ファイル名は Content-Disposition）
    exportCsv: async (body) => {
        try {
            const r = await axios.post(`${BASE}/export`, body, { responseType: 'blob', timeout: 0 });
            return {
                blob: r.data,
                count: Number(r.headers['x-export-count'] ?? 0),
                fileName: fileNameOf(r.headers['content-disposition']) || 'meibo.csv',
            };
        } catch (e) {
            const data = e.response?.data;
            if (data instanceof Blob) {
                try { e.response.data = JSON.parse(await data.text()); } catch { e.response.data = null; }
            }
            return toError(e);
        }
    },
    // ---- 名簿のラベル ----
    // 一覧（[{ id, name, color, count }]。名前の順）
    personLabels: () => get('/person-labels'),
    // 作る・名前と色を変える：同じ名前があれば 409（code: 'name_taken'）
    createPersonLabel: (l) => send('post', '/person-labels', l),
    updatePersonLabel: (id, l) => send('put', `/person-labels/${id}`, l),
    // 消す（付いていた分も消える。人は消えない）→ { removed }
    deletePersonLabel: (id) => send('delete', `/person-labels/${id}`),
    // いまの絞り込みに合う人数 → { matched, already, to_attach }
    bulkLabelPreview: (id, filters) => get(`/person-labels/${id}/bulk-preview`, filters),
    // いまの絞り込みに合う人全員に付ける（attach）・から外す（detach）。人数が変わっていたら 409（code: 'count_changed'）
    bulkLabel: (id, filters, action, expectedCount) =>
        send('post', `/person-labels/${id}/bulk`, { ...clean(filters), action, expected_count: expectedCount }),
    // 1 人に付ける・外す → 一覧の 1 行（labels つき）
    attachLabel: (personId, labelId) => send('post', `/persons/${personId}/labels/${labelId}`),
    detachLabel: (personId, labelId) => send('delete', `/persons/${personId}/labels/${labelId}`),
    stats: () => get('/stats'),
    map: (params) => get('/map', params),
};
