// 名簿：「QRで探す」（宛名ラベルの QR＝統合ID でその人を開く）の画面の部品。
// 読んだ文字の確かめ・結果の分け方・カメラの開け閉め（読んだら・閉じたら止まる）を、カメラの代わりの偽物で確かめる。
// 実行：npm run test:js（node の標準の試験。追加の依存なし）
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import {
    parseMasterCode, createScanSession, startZxingReader, cameraSupport,
    lookupErrorKind, cameraErrorKind, RESULT_MESSAGES,
} from '../../resources/js/services/meibo/qrLookup.js';
import { dummyAdapter } from '../../resources/js/services/meibo/dummyAdapter.js';

// ---------------------------------------------------------------- 読んだ文字の確かめ

test('統合IDの形：英数字・_・- の 12 文字までだけ通す。前後の空白は外す', () => {
    assert.deepEqual(parseMasterCode('M000123'), { ok: true, code: 'M000123' });
    assert.deepEqual(parseMasterCode('  M000123\n'), { ok: true, code: 'M000123' });
    assert.deepEqual(parseMasterCode('A-1_b'), { ok: true, code: 'A-1_b' });
    assert.deepEqual(parseMasterCode('ABCDEFGHIJKL'), { ok: true, code: 'ABCDEFGHIJKL' });
    assert.deepEqual(parseMasterCode('ABCDEFGHIJKLM'), { ok: false, reason: 'format' });
    assert.deepEqual(parseMasterCode('Ｍ０００１２３'), { ok: false, reason: 'format' });
    assert.deepEqual(parseMasterCode('M000123;x'), { ok: false, reason: 'format' });
    assert.deepEqual(parseMasterCode('山田 花子'), { ok: false, reason: 'format' });
});

test('URL の QR は URL として分ける（開かない・照会に送らない）', () => {
    for (const s of ['https://example.com/M000123', 'http://x', 'line://ti/p/abc', 'javascript:alert(1)', 'mailto:a@example.com']) {
        assert.deepEqual(parseMasterCode(s), { ok: false, reason: 'url' }, s);
    }
});

test('空・文字以外は empty', () => {
    for (const s of ['', '   ', null, undefined, 123, {}]) {
        assert.deepEqual(parseMasterCode(s), { ok: false, reason: 'empty' });
    }
});

// ---------------------------------------------------------------- 結果の分け方

test('照会のエラーは見つからない・形違い・そのほかに分ける', () => {
    assert.equal(lookupErrorKind({ code: 'not_found' }), 'not_found');
    assert.equal(lookupErrorKind({ code: 'invalid_format' }), 'invalid_format');
    assert.equal(lookupErrorKind({ code: 'name_taken' }), 'error');
    assert.equal(lookupErrorKind(new Error('Network Error')), 'error');
});

test('カメラのエラーは拒否・カメラなし・https でない・そのほかに分ける', () => {
    assert.equal(cameraErrorKind({ name: 'NotAllowedError' }), 'denied');
    assert.equal(cameraErrorKind({ name: 'NotFoundError' }), 'no_camera');
    assert.equal(cameraErrorKind({ name: 'OverconstrainedError' }), 'no_camera');
    assert.equal(cameraErrorKind({ name: 'unsupported' }), 'no_camera');
    assert.equal(cameraErrorKind({ name: 'insecure' }), 'insecure');
    assert.equal(cameraErrorKind({ name: 'NotReadableError' }), 'error');
});

test('どの結果にも題と説明がある', () => {
    for (const k of ['not_found', 'invalid_format', 'url', 'unreadable', 'denied', 'no_camera', 'insecure', 'error']) {
        assert.ok(RESULT_MESSAGES[k]?.title && RESULT_MESSAGES[k]?.body, k);
    }
    // 見つからない・形違い・読めないは、それぞれ違う文で知らせる
    const titles = ['not_found', 'invalid_format', 'unreadable'].map((k) => RESULT_MESSAGES[k].title);
    assert.equal(new Set(titles).size, 3);
});

test('カメラを開けるか：https（安全な接続）で getUserMedia があるときだけ', () => {
    const md = { getUserMedia: () => {} };
    assert.equal(cameraSupport({ isSecureContext: false, navigator: { mediaDevices: md } }), 'insecure');
    assert.equal(cameraSupport({ isSecureContext: true, navigator: {} }), 'unsupported');
    assert.equal(cameraSupport({ isSecureContext: true, navigator: { mediaDevices: md } }), 'ok');
});

test('https でない（node の中）ではカメラを開こうとせず insecure で断る', async () => {
    await assert.rejects(startZxingReader(null, () => {}), { name: 'insecure' });
});

// ---------------------------------------------------------------- カメラの開け閉め

/** カメラの代わり：開いた数・止めた数を数え、read(text) で QR を読ませる */
function fakeCamera({ openDelay = false } = {}) {
    const cam = { opened: 0, stopped: 0, onText: null, release: null, failWith: null };
    cam.startReader = (video, onText) => {
        if (cam.failWith) return Promise.reject(cam.failWith);
        cam.opened++;
        cam.onText = onText;
        const controls = { stop: () => { cam.stopped++; } };
        if (!openDelay) return Promise.resolve(controls);
        return new Promise((resolve) => { cam.release = () => resolve(controls); });
    };
    cam.read = (text) => cam.onText(text);
    return cam;
}

/** 時間の代わり：fire() で待ち時間を過ぎたことにする */
function fakeTimers() {
    const t = { pending: new Map(), seq: 0 };
    t.setTimer = (fn) => { const id = ++t.seq; t.pending.set(id, fn); return id; };
    t.clearTimer = (id) => { t.pending.delete(id); };
    t.fire = () => { const fns = [...t.pending.values()]; t.pending.clear(); fns.forEach((f) => f()); };
    return t;
}

test('1 つ読んだらその時点でカメラを止め、読んだ文字を 1 回だけ渡す', async () => {
    const cam = fakeCamera();
    const codes = [];
    const s = createScanSession({ startReader: cam.startReader, onCode: (c) => codes.push(c) });
    await s.start({});
    assert.equal(s.running, true);
    cam.read('M000123');
    cam.read('M000124'); // 止めた後に届いたものは捨てる
    assert.deepEqual(codes, ['M000123']);
    assert.equal(cam.stopped, 1);
    assert.equal(s.running, false);
});

test('閉じたら（stop）カメラを止める。何度呼んでもよい', async () => {
    const cam = fakeCamera();
    const s = createScanSession({ startReader: cam.startReader, onCode: () => assert.fail('読んでいない') });
    await s.start({});
    s.stop();
    s.stop();
    assert.equal(cam.stopped, 1);
    assert.equal(s.running, false);
});

test('カメラが開き切る前に閉じたら、開いた時点ですぐ止める（つけっぱなしにしない）', async () => {
    const cam = fakeCamera({ openDelay: true });
    const s = createScanSession({ startReader: cam.startReader, onCode: () => {} });
    const p = s.start({});
    s.stop();
    cam.release();
    await p;
    assert.equal(cam.opened, 1);
    assert.equal(cam.stopped, 1);
    assert.equal(s.running, false);
});

test('もう一度読む：前のカメラを止めてから開き直す', async () => {
    const cam = fakeCamera();
    const codes = [];
    const s = createScanSession({ startReader: cam.startReader, onCode: (c) => codes.push(c) });
    await s.start({});
    await s.start({});
    assert.equal(cam.opened, 2);
    assert.equal(cam.stopped, 1);
    cam.read('M000001');
    assert.deepEqual(codes, ['M000001']);
    assert.equal(cam.stopped, 2);
});

test('しばらく読めないときは onSlow で知らせる（読み続ける）。読めたら・閉じたら知らせない', async () => {
    const cam = fakeCamera();
    const t = fakeTimers();
    let slow = 0;
    const s = createScanSession({ startReader: cam.startReader, onCode: () => {}, onSlow: () => slow++, setTimer: t.setTimer, clearTimer: t.clearTimer });
    await s.start({});
    t.fire();
    assert.equal(slow, 1);
    assert.equal(s.running, true);

    await s.start({});
    cam.read('M000001');
    t.fire();
    assert.equal(slow, 1);

    await s.start({});
    s.stop();
    t.fire();
    assert.equal(slow, 1);
});

test('カメラを開けないときはエラーを返し、動いていない状態に戻る', async () => {
    const cam = fakeCamera();
    cam.failWith = Object.assign(new Error('denied'), { name: 'NotAllowedError' });
    const s = createScanSession({ startReader: cam.startReader, onCode: () => {} });
    await assert.rejects(s.start({}), { name: 'NotAllowedError' });
    assert.equal(s.running, false);
});

test('カメラを開いている間に止めた（手入力に切り替えた）ら、あとから届いた失敗は投げない', async () => {
    let reject;
    const s = createScanSession({
        startReader: () => new Promise((_, rj) => { reject = rj; }),
        onCode: () => {},
    });
    const p = s.start({});
    s.stop();
    reject(Object.assign(new Error('denied'), { name: 'NotAllowedError' }));
    await p; // 投げない
    assert.equal(s.running, false);
});

// ---------------------------------------------------------------- 照会（ダミー）

test('ダミー：統合IDの完全一致で 1 人を返す。無ければ not_found、形違いは invalid_format', async () => {
    const p = await dummyAdapter.lookupByCode(' M000005 ');
    assert.equal(p.id, 5);
    assert.equal(p.code, 'M000005');
    assert.equal('lat' in p, false);
    await assert.rejects(dummyAdapter.lookupByCode('M999999'), { code: 'not_found' });
    await assert.rejects(dummyAdapter.lookupByCode('m000005'), { code: 'not_found' });
    await assert.rejects(dummyAdapter.lookupByCode('https://example.com/'), { code: 'invalid_format' });
});

// ---------------------------------------------------------------- 画面への組み込み

test('名簿一覧に「QRで探す」があり、見つかった人は詳細（DM状態の変更）を開く', async () => {
    const page = await readFile(new URL('../../resources/js/Pages/Admin/Meibo/Index.vue', import.meta.url), 'utf8');
    assert.match(page, /QRで探す/);
    assert.match(page, /<QrLookupDialog v-model:open="qrOpen" :api="api" @found="openEdit" \/>/);
});

test('読み取りの部品：閉じたら・隠れたら・外したらカメラを止め、URL を開く処理を持たない', async () => {
    const vue = await readFile(new URL('../../resources/js/Components/Meibo/QrLookupDialog.vue', import.meta.url), 'utf8');
    assert.match(vue, /function close\(\) \{\s*stopCamera\(\);/);
    assert.match(vue, /else \{\s*stopCamera\(\);\s*\}/); // open が false になったら止める
    assert.match(vue, /document\.hidden && cameraState\.value !== 'off'\) stopCamera\(\)/);
    assert.match(vue, /onBeforeUnmount\(\(\) => \{[\s\S]*stopCamera\(\);/);
    assert.doesNotMatch(vue, /window\.open|location\.(href|assign|replace)|router\.visit/);
    // 映像・写真を送る・保存する処理を持たない（照会に送るのは統合IDだけ）
    assert.doesNotMatch(vue, /toDataURL|toBlob|canvas|FormData|localStorage|sessionStorage/);
    assert.match(vue, /api\.lookupByCode\(parsed\.code\)/);
});
