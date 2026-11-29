import { ref, watch } from 'vue';

/**
 * CSV 出力の「出力する列」の選択（顧客一覧・名簿で共通）。
 * 選んだ列は端末の localStorage に保存し、次回以降も引き継ぐ（保存が空・壊れているときは既定の列）。
 * 列は常に画面の並び（keys() の順）で持つ。
 *
 * @param {string} storageKey localStorage のキー
 * @param {() => string[]} keys 選べる列（表示順）
 * @param {() => string[]} defaults 既定の列（「初期設定に戻す」で戻る列）
 */
export function useCsvColumns(storageKey, keys, defaults) {
    const sanitize = (cols) => (Array.isArray(cols) ? keys().filter((k) => cols.includes(k)) : []);
    const load = () => {
        try {
            const saved = sanitize(JSON.parse(localStorage.getItem(storageKey)));
            if (saved.length) return saved;
        } catch (e) { /* ignore */ }
        return sanitize(defaults());
    };

    const columns = ref(load());
    watch(columns, (cols) => {
        try { localStorage.setItem(storageKey, JSON.stringify(cols)); } catch (e) { /* ignore */ }
    });

    const set = (cols) => { columns.value = sanitize(cols); };

    return {
        columns,
        set,
        toggle: (key) => {
            const s = new Set(columns.value);
            if (s.has(key)) s.delete(key); else s.add(key);
            set([...s]);
        },
        selectAll: () => { columns.value = [...keys()]; },
        clear: () => { columns.value = []; },
        reset: () => set(defaults()),
    };
}
