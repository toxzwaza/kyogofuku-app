import { nextTick } from 'vue';

/**
 * 予約の確認画面で「戻る」「修正」を押したとき。
 * 入力値はそのまま（フォームは v-show で残っている）。「修正」のときは押した項目の欄までスクロールする。
 *
 * @param {import('vue').Ref<string>} currentStep 'form' / 'confirm' / 'success'
 * @param {string|undefined} field ConfirmReservation が emit('back', field) で渡す項目名
 */
export async function backToReserveForm(currentStep, field) {
    currentStep.value = 'form';
    if (typeof field !== 'string' || !field) return;
    await nextTick();
    const root = document.getElementById('reserveForm');
    if (!root) return;

    let target = null;
    if (field === 'venue') {
        // 日時・会場を選び直す：フォームの一番上（会場の選択）へ
        target = root;
    } else {
        const key = field === 'seijin_year' ? 'birth_date' : field;
        target = root.querySelector(`[data-field="${key}"]`);
        if (!target || field === 'optional') {
            const details = root.querySelector('[data-field="optional"]');
            if (details) {
                details.open = true;
                target = target || details;
            }
        }
    }
    if (!target) return;

    target.scrollIntoView({ block: field === 'venue' ? 'start' : 'center', behavior: 'smooth' });
    const isTouch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    if (!isTouch && field !== 'venue') {
        const input = target.matches('input, select, textarea')
            ? target
            : target.querySelector('input:not([type=hidden]), select, textarea');
        if (input) input.focus({ preventScroll: true });
    }
}
