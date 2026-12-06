<template>
    <Head title="スタッフ編集" />

    <AdminLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-brand-text leading-tight">スタッフ編集</h2>
                <Link
                    :href="route('admin.users.index')"
                    class="text-brand-primary hover:text-brand-primary-hover"
                >
                    ← スタッフ一覧に戻る
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-brand-surface overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <form @submit.prevent="submit">
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">名前 <span class="text-red-500">*</span></label>
                                    <input
                                        v-model="form.name"
                                        type="text"
                                        required
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    />
                                    <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">メールアドレス <span class="text-red-500">*</span></label>
                                    <input
                                        v-model="form.email"
                                        type="email"
                                        required
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    />
                                    <div v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">ログインID</label>
                                    <input
                                        v-model="form.login_id"
                                        type="text"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                        placeholder="メールアドレスが使えない場合のログインID（任意）"
                                    />
                                    <p class="mt-1 text-sm text-brand-text-muted">メールアドレスまたはログインIDでログインできます</p>
                                    <div v-if="form.errors.login_id" class="mt-1 text-sm text-red-600">{{ form.errors.login_id }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">テーマカラー</label>
                                    <div class="flex items-center space-x-3">
                                        <input
                                            v-model="form.theme_color"
                                            type="color"
                                            class="h-10 w-20 rounded-md border-brand-border shadow-sm cursor-pointer"
                                        />
                                        <input
                                            v-model="form.theme_color"
                                            type="text"
                                            pattern="^#[0-9A-Fa-f]{6}$"
                                            placeholder="#000000"
                                            class="flex-1 rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                        />
                                    </div>
                                    <p class="mt-1 text-sm text-brand-text-muted">スタッフごとのテーマカラーを設定できます（任意）</p>
                                    <div v-if="form.errors.theme_color" class="mt-1 text-sm text-red-600">{{ form.errors.theme_color }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">パスワード</label>
                                    <input
                                        v-model="form.password"
                                        type="password"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    />
                                    <p class="mt-1 text-sm text-brand-text-muted">変更しない場合は空欄のままにしてください</p>
                                    <div v-if="form.errors.password" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">パスワード（確認）</label>
                                    <input
                                        v-model="form.password_confirmation"
                                        type="password"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    />
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-sm font-medium text-brand-text">権限</label>
                                        <Link
                                            :href="route('admin.users.permissions')"
                                            class="text-sm text-brand-primary hover:text-brand-primary-hover"
                                        >
                                            権限ごとに持っている人を見る
                                        </Link>
                                    </div>
                                    <p class="mb-2 text-sm text-brand-text-muted">
                                        チェックした権限の画面・操作が使えます。チェックがない人も、クレジットの閲覧はできます。
                                    </p>
                                    <PermissionTemplateSelect
                                        v-model:template-id="form.permission_template_id"
                                        v-model:permissions="form.permissions"
                                        class="mb-3"
                                        :templates="permissionTemplates"
                                        :all-keys="allPermissionKeys"
                                        :lock-system-admin="isSelf"
                                    />
                                    <div v-if="form.errors.permission_template_id" class="mb-2 text-sm text-red-600">{{ form.errors.permission_template_id }}</div>
                                    <PermissionCheckboxes
                                        v-model="form.permissions"
                                        :groups="permissionGroups"
                                        :lock-system-admin="isSelf"
                                    />
                                    <div v-if="form.errors.permissions" class="mt-1 text-sm text-red-600">{{ form.errors.permissions }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">勤務属性</label>
                                    <select
                                        v-model="form.work_attribute_id"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    >
                                        <option :value="null">未設定</option>
                                        <option v-for="wa in workAttributes" :key="wa.id" :value="wa.id">{{ wa.name }}</option>
                                    </select>
                                    <p class="mt-1 text-sm text-brand-text-muted">給与用のベース勤務時間に使用します</p>
                                    <div v-if="form.errors.work_attribute_id" class="mt-1 text-sm text-red-600">{{ form.errors.work_attribute_id }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-1">休憩の取り方 <span class="text-red-500">*</span></label>
                                    <select
                                        v-model="form.break_mode"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    >
                                        <option value="manual">都度入力（打刻画面の「休憩」ボタンから登録）</option>
                                        <option value="fixed">所定固定（毎回同じ休憩時間を自動控除）</option>
                                    </select>
                                    <p class="mt-1 text-sm text-brand-text-muted">休憩が変動する人は「都度入力」、一定の人は「所定固定」を選びます</p>
                                    <div v-if="form.errors.break_mode" class="mt-1 text-sm text-red-600">{{ form.errors.break_mode }}</div>
                                </div>

                                <div v-if="form.break_mode === 'fixed'">
                                    <label class="block text-sm font-medium text-brand-text mb-1">所定休憩（分） <span class="text-red-500">*</span></label>
                                    <input
                                        v-model.number="form.scheduled_break_minutes"
                                        type="number"
                                        min="0"
                                        max="600"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    />
                                    <p class="mt-1 text-sm text-brand-text-muted">例: 60 = 1時間 / 85 = 1時間25分 / 90 = 1時間30分 / 0 = 休憩なし<span v-if="breakHint">（{{ breakHint }}）</span></p>
                                    <div v-if="form.errors.scheduled_break_minutes" class="mt-1 text-sm text-red-600">{{ form.errors.scheduled_break_minutes }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-brand-text mb-2">所属店舗</label>
                                    <div v-if="shops && shops.length > 0" class="space-y-2">
                                        <label
                                            v-for="shop in shops"
                                            :key="shop.id"
                                            class="flex items-center"
                                        >
                                            <input
                                                v-model="form.shop_ids"
                                                type="checkbox"
                                                :value="shop.id"
                                                @change="onShopToggle(shop.id, $event.target.checked)"
                                                class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                            />
                                            <span class="ml-2 text-sm text-brand-text">{{ shop.name }}</span>
                                        </label>
                                    </div>
                                    <p v-else class="text-sm text-brand-text-muted">店舗が登録されていません</p>
                                </div>

                                <div v-if="form.shop_ids && form.shop_ids.length > 0">
                                    <label class="block text-sm font-medium text-brand-text mb-2">デフォルト店舗</label>
                                    <select
                                        v-model="form.main_shop_id"
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    >
                                        <option value="">デフォルト店舗を選択してください</option>
                                        <option
                                            v-for="shopId in form.shop_ids"
                                            :key="shopId"
                                            :value="shopId"
                                        >
                                            {{ getShopName(shopId) }}
                                        </option>
                                    </select>
                                    <p class="mt-1 text-sm text-brand-text-muted">ダッシュボードのカレンダーで最初に表示される店舗を設定します</p>
                                </div>

                                <div class="flex justify-end space-x-4 pt-4">
                                    <Link
                                        :href="route('admin.users.index')"
                                        class="px-4 py-2 border border-brand-border rounded-md text-brand-text hover:bg-brand-surface-2"
                                    >
                                        キャンセル
                                    </Link>
                                    <button
                                        type="submit"
                                        :disabled="form.processing"
                                        class="px-4 py-2 bg-brand-primary text-white rounded-md hover:bg-brand-primary-hover disabled:bg-gray-400"
                                    >
                                        {{ form.processing ? '更新中...' : '更新' }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PermissionCheckboxes from '@/Components/Admin/PermissionCheckboxes.vue';
import PermissionTemplateSelect from '@/Components/Admin/PermissionTemplateSelect.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    user: Object,
    shops: Array,
    workAttributes: {
        type: Array,
        default: () => [],
    },
    main_shop_id: Number,
    permissionGroups: {
        type: Array,
        default: () => [],
    },
    permissionTemplates: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Array,
        default: () => [],
    },
    isSelf: {
        type: Boolean,
        default: false,
    },
});

const form = useForm({
    name: props.user.name,
    email: props.user.email,
    login_id: props.user.login_id || '',
    theme_color: props.user.theme_color || '',
    permissions: [...(props.userPermissions || [])],
    permission_template_id: props.user.permission_template_id ?? null,
    work_attribute_id: props.user.work_attribute_id ?? '',
    break_mode: props.user.break_mode || 'manual',
    scheduled_break_minutes: props.user.scheduled_break_minutes ?? null,
    password: '',
    password_confirmation: '',
    shop_ids: props.user.shops ? props.user.shops.map(shop => shop.id) : [],
    main_shop_id: props.main_shop_id || null,
});

const allPermissionKeys = computed(() => props.permissionGroups.flatMap((g) => g.permissions.map((p) => p.key)));

const breakHint = computed(() => {
    const m = form.scheduled_break_minutes;
    if (!m || m <= 0) return '';
    const h = Math.floor(m / 60);
    const min = m % 60;
    return h === 0 ? `${min}分` : (min === 0 ? `${h}時間` : `${h}時間${min}分`);
});

const getShopName = (shopId) => {
    const shop = props.shops.find(s => s.id === shopId);
    return shop ? shop.name : '';
};

const onShopToggle = (shopId, checked) => {
    // チェックが外された場合、その店舗がデフォルト店舗ならクリア
    if (!checked && form.main_shop_id === shopId) {
        form.main_shop_id = null;
    }
};

const submit = () => {
    form.put(route('admin.users.update', props.user.id));
};
</script>

