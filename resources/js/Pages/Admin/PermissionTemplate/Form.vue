<template>
    <Head :title="isEdit ? `権限テンプレート: ${template.name}` : '権限テンプレートの追加'" />

    <AdminLayout :breadcrumb="[{ label: 'マスタ' }, { label: '権限テンプレート', href: route('admin.permission-templates.index') }, { label: isEdit ? template.name : '追加' }]">
        <UiPageHeader
            :title="isEdit ? '権限テンプレートの編集' : '権限テンプレートの追加'"
            description="テンプレートに入れる権限を選びます。ここを直しても、このテンプレートから付けた人の権限は自動では変わりません。"
        >
            <template #actions>
                <UiButton variant="ghost" :href="route('admin.permission-templates.index')">
                    一覧へ戻る
                </UiButton>
            </template>
        </UiPageHeader>

        <div v-if="$page.props.flash?.success" class="mb-4 p-3 bg-green-100 text-green-800 rounded-md text-sm" data-flash-success>
            {{ $page.props.flash.success }}
        </div>

        <div class="max-w-4xl space-y-6">
            <UiCard variant="default" padding="md">
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-brand-text mb-1" for="template-name">名前 <span class="text-red-500">*</span></label>
                            <input id="template-name" v-model="form.name" type="text" required maxlength="100" class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary" />
                            <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-brand-text mb-1" for="template-sort">並び順</label>
                            <input id="template-sort" v-model.number="form.sort_order" type="number" min="0" class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary" />
                            <div v-if="form.errors.sort_order" class="mt-1 text-sm text-red-600">{{ form.errors.sort_order }}</div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-brand-text mb-1" for="template-description">説明</label>
                        <textarea id="template-description" v-model="form.description" rows="2" maxlength="1000" class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary" />
                        <div v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-brand-text mb-2">権限</label>
                        <PermissionCheckboxes v-model="form.permissions" :groups="permissionGroups" />
                        <div v-if="form.errors.permissions" class="mt-1 text-sm text-red-600">{{ form.errors.permissions }}</div>
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <UiButton variant="ghost" :href="route('admin.permission-templates.index')">キャンセル</UiButton>
                        <UiButton type="submit" variant="primary" :loading="form.processing">
                            {{ isEdit ? '保存' : '作成' }}
                        </UiButton>
                    </div>
                </form>
            </UiCard>

            <UiCard v-if="isEdit" variant="default" padding="md">
                <h2 class="text-base font-semibold text-brand-text">このテンプレートの人</h2>
                <p class="mt-1 text-sm text-brand-text-muted">
                    このテンプレートから権限を付けた人です（{{ users.length }}人）。
                    <span v-if="adjustedCount">うち {{ adjustedCount }}人は、テンプレートから調整があります。</span>
                </p>
                <ul v-if="users.length" class="mt-3 flex flex-wrap gap-2">
                    <li v-for="u in users" :key="u.id">
                        <Link
                            :href="route('admin.users.edit', u.id)"
                            class="inline-flex items-center rounded border border-brand-border px-2 py-0.5 text-sm text-brand-text hover:bg-brand-surface-2"
                        >
                            {{ u.name }}
                        </Link>
                    </li>
                </ul>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <UiButton
                        variant="danger"
                        :disabled="!users.length || form.isDirty"
                        data-reapply-button
                        @click="reapplyOpen = true"
                    >
                        このテンプレートの人に付け直す
                    </UiButton>
                    <span v-if="form.isDirty" class="text-xs text-amber-700">先に「保存」してください（保存した中身で付け直します）。</span>
                    <span v-else-if="!users.length" class="text-xs text-brand-text-muted">このテンプレートの人はいません。</span>
                </div>
            </UiCard>
        </div>

        <UiDialog v-if="isEdit" v-model:open="reapplyOpen" title="このテンプレートの人に付け直す">
            <div class="space-y-2 text-sm text-brand-text-muted">
                <p>
                    テンプレート「<span class="font-medium text-brand-text">{{ template.name }}</span>」の人
                    <span class="font-medium text-brand-text">{{ targetCount }}人</span>の権限を、今のテンプレートの中身に付け直します。
                    人ごとに調整していた分は消えます。
                </p>
                <p v-if="selfSkipped">
                    自分の「スタッフ・権限の管理」は外せないため、自分は付け直しません。
                </p>
                <p>付け直したことは操作ログに残ります。</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="reapplyOpen = false">キャンセル</UiButton>
                <UiButton variant="danger" :loading="reapplying" @click="confirmReapply">付け直す</UiButton>
            </template>
        </UiDialog>
    </AdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PermissionCheckboxes from '@/Components/Admin/PermissionCheckboxes.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { UiPageHeader, UiButton, UiCard, UiDialog } from '@/Components/UI';

const props = defineProps({
    template: { type: Object, default: null },
    permissionGroups: { type: Array, default: () => [] },
    nextSortOrder: { type: Number, default: 0 },
    users: { type: Array, default: () => [] },
    adjustedCount: { type: Number, default: 0 },
    selfSkipped: { type: Boolean, default: false },
});

const isEdit = computed(() => !!props.template);

const form = useForm({
    name: props.template?.name ?? '',
    description: props.template?.description ?? '',
    sort_order: props.template?.sort_order ?? props.nextSortOrder,
    permissions: [...(props.template?.permissions ?? [])],
});

const submit = () => {
    if (isEdit.value) {
        form.put(route('admin.permission-templates.update', props.template.id), {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
    } else {
        form.post(route('admin.permission-templates.store'));
    }
};

const targetCount = computed(() => props.users.length - (props.selfSkipped ? 1 : 0));

const reapplyOpen = ref(false);
const reapplying = ref(false);

const confirmReapply = () => {
    reapplying.value = true;
    router.post(route('admin.permission-templates.reapply', props.template.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            reapplying.value = false;
            reapplyOpen.value = false;
        },
    });
};
</script>
