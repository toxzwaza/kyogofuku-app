/**
 * 名簿一覧の「QRで探す」の中身（画面の部品 QrLookupDialog.vue から使う。Vue に依存しないので node の試験で確かめられる）。
 *
 * 宛名ラベルの QR は統合ID（master_code）の文字列そのもの。読んだ文字は
 *  - 決まった形（サーバーの MeiboPerson::MASTER_CODE_PATTERN と同じ）のときだけ照会に送る。URL などは開かない・送らない
 *  - 写真・映像はどこにも送らず保存もしない（カメラの映像は画面の <video> に映すだけ）
 * カメラは 1 つ読んだら・閉じたら・止めたら必ず止める（createScanSession）。
 */

/** 統合ID の形：英数字・「_」「-」で 12 文字まで（取り込み MeiboImporter・列の長さと同じ） */
export const MASTER_CODE_RE = /^[A-Za-z0-9_-]{1,12}$/;

/**
 * 読んだ文字（または手入力）を統合ID として確かめる。
 * @returns {{ ok: true, code: string } | { ok: false, reason: 'empty' | 'url' | 'format' }}
 */
export function parseMasterCode(text) {
    const s = typeof text === 'string' ? text.trim() : '';
    if (!s) return { ok: false, reason: 'empty' };
    if (MASTER_CODE_RE.test(s)) return { ok: true, code: s };
    // 「http:」「https:」「line:」などの形は URL として分けて知らせる（自動では開かない）
    if (/^[a-z][a-z0-9+.-]*:/i.test(s)) return { ok: false, reason: 'url' };
    return { ok: false, reason: 'format' };
}

/** 結果ごとの表示（題・説明）。kind は found 以外の結果 */
export const RESULT_MESSAGES = {
    not_found: {
        title: '名簿に見つかりません',
        body: 'この統合IDの人は名簿にいません。番号を確かめるか、名簿一覧のキーワードで探してください。',
    },
    invalid_format: {
        title: '統合IDの形ではありません',
        body: '名簿の宛名ラベルのQRではないようです。ラベルの右下のQRを読むか、統合ID（例：M000123）を入力してください。',
    },
    url: {
        title: '統合IDの形ではありません（URL のQR）',
        body: 'URL などのQRは開きません。名簿の宛名ラベルのQRを読んでください。',
    },
    unreadable: {
        title: 'QRを読み取れません',
        body: '明るい場所で、QRが枠いっぱいに入るよう近づけてください。読めないときは下に統合IDを入力して探せます。',
    },
    denied: {
        title: 'カメラが許可されていません',
        body: 'ブラウザの設定でこのサイトのカメラを許可するか、下に統合IDを入力して探してください。',
    },
    no_camera: {
        title: 'カメラが見つかりません',
        body: 'この端末ではカメラを使えません。下に統合IDを入力して探してください。',
    },
    insecure: {
        title: 'この接続ではカメラを使えません',
        body: 'カメラは https のページでだけ使えます。下に統合IDを入力して探してください。',
    },
    error: {
        title: '探せませんでした',
        body: '時間をおいてもう一度試すか、下に統合IDを入力してください。',
    },
};

/** 照会のエラー（dbAdapter・dummyAdapter の Error の code）を結果の種類にする */
export function lookupErrorKind(err) {
    const code = err?.code;
    if (code === 'not_found' || code === 'invalid_format') return code;
    return 'error';
}

/** カメラを開けなかったときのエラーを結果の種類にする */
export function cameraErrorKind(err) {
    const name = err?.name || err?.code || '';
    if (name === 'insecure') return 'insecure';
    if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') return 'denied';
    if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError' || name === 'unsupported') return 'no_camera';
    return 'error';
}

/** この画面でカメラを開けるか（https または localhost で、getUserMedia がある） */
export function cameraSupport(win = globalThis) {
    if (!win?.isSecureContext) return 'insecure';
    if (!win?.navigator?.mediaDevices?.getUserMedia) return 'unsupported';
    return 'ok';
}

/**
 * カメラで読む 1 回分。
 *  - startReader(video, onText) はカメラを開いて読み始め、{ stop() } を返す（Promise）
 *  - 最初に読めた 1 つだけを onCode に渡し、その時点でカメラを止める（続けて読まない）
 *  - stop() は何度呼んでもよい。カメラが開き切る前に stop() されたら、開いた時点ですぐ止める
 *    （開けなかったときも、その失敗は投げない＝止めた後の画面の結果を上書きしない）
 *  - slowAfterMs たっても読めないときは onSlow を 1 回呼ぶ（読み続ける）
 */
export function createScanSession({
    startReader,
    onCode,
    onSlow = () => {},
    slowAfterMs = 15000,
    setTimer = (fn, ms) => setTimeout(fn, ms),
    clearTimer = (t) => clearTimeout(t),
}) {
    let controls = null;
    let running = false;
    let generation = 0;
    let timer = null;

    const clear = () => {
        if (timer !== null) clearTimer(timer);
        timer = null;
    };

    const stop = () => {
        generation++;
        running = false;
        clear();
        const c = controls;
        controls = null;
        if (c) {
            try { c.stop(); } catch { /* 止め済み */ }
        }
    };

    const start = async (video) => {
        stop();
        const mine = generation;
        running = true;
        let done = false;
        const onText = (text) => {
            if (done || mine !== generation) return;
            done = true;
            stop();
            onCode(text);
        };
        let c;
        try {
            c = await startReader(video, onText);
        } catch (e) {
            // 開いている間に閉じられた・手入力に切り替えた：あとから届いた失敗は知らせない（画面の結果を上書きしない）
            if (mine !== generation) return;
            running = false;
            throw e;
        }
        // 開いている間に閉じられた・読み終えた・別の start が始まった：開いたカメラをすぐ止める
        if (mine !== generation) {
            try { c?.stop(); } catch { /* 止め済み */ }
            return;
        }
        controls = c;
        timer = setTimer(() => {
            timer = null;
            if (mine === generation) onSlow();
        }, slowAfterMs);
    };

    return {
        start,
        stop,
        get running() { return running; },
    };
}

/** @zxing/browser で背面のカメラ（あれば）を開いて QR を読み始める。返り値は { stop() } */
export async function startZxingReader(video, onText) {
    const support = cameraSupport();
    if (support !== 'ok') throw Object.assign(new Error(support), { name: support });
    // 読み取りの部品は「QRで探す」を開いたときだけ読み込む（名簿一覧を開くだけなら読まない）
    const { BrowserQRCodeReader } = await import('@zxing/browser');
    const reader = new BrowserQRCodeReader(undefined, { delayBetweenScanAttempts: 150 });
    return reader.decodeFromConstraints(
        { audio: false, video: { facingMode: { ideal: 'environment' } } },
        video,
        (result) => {
            if (result) onText(result.getText());
        },
    );
}
