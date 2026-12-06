<template>
    <Head title="権限テンプレート" />

    <AdminLayout :breadcrumb="[{ label: 'マスタ' }, { label: '権限テンプレート' }]">
        <UiPageHeader
            title="権限テンプレート"
            description="スタッフに権限を付けるときのひな形です。スタッフ編集でテンプレートを選ぶと権限のチェックが入れ替わり、そのあと人ごとに調整できます。"
        >
            <template #actions>
                <UiButton variant="ghost" :href="route('admin.users.index')">
                    スタッフ一覧へ
                </UiButton>
                <UiButton variant="primary" :href="route('admin.permission-templates.create')">
                    <template #leading><Plus :size="14" /></template>
                    新規追加
                </UiButton>
            </template>
        </UiPageHeader>

        <div v-if="$page.props.flash?.success" class="mb-4 p-3 bg-green-100 text-green-800 rounded-md text-sm">
            {{ $page.props.flash.success }}
        </div>

        <p class="mb-4 text-sm text-brand-text-muted">
            テンプレートを直しても、そのテンプレートから付けた人の権限は自動では変わりません。
            変えるときは、テンプレートの編集画面の「このテンプレートの人に付け直す」を使います。
        </p>

        <UiDataTable
            :columns="columns"
            :rows="templates || []"
            empty-message="テンプレートが登録されていません。"
        >
            <template #cell-sort_order="{ value }">
                <span class="text-brand-text-muted tabular-nums">{{ value }}</span>
            </template>
            <template #cell-name="{ row }">
                <Link :href="route('admin.permission-templates.edit', row.id)" class="font-medium text-brand-primary hover:text-brand-primary-hover">
                    {{ row.name }}
                </Link>
                <div v-if="row.description" class="text-xs text-brand-text-muted">{{ row.description }}</div>
            </template>
            <template #cell-permissions="{ row }">
                <span v-if="row.is_system_admin" class="text-sm">すべての権限</span>
                <span v-else-if="row.permission_names.length" class="text-sm">{{ row.permission_names.join('・') }}</span>
                <span v-else class="text-sm text-brand-text-muted">なし</span>
            </template>
            <template #cell-users_count="{ value }">
                <span class="tabular-nums">{{ value }}人</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <UiButton size="sm" variant="ghost" :href="route('admin.permission-templates.edit', row.id)">
                        <Pencil :size="13" />
                    </UiButton>
                    <UiButton size="sm" variant="ghost" class="text-brand-danger" @click="askDelete(row)">
                        <Trash2 :size="13" />
                    </UiButton>
                </div>
            </template>
        </UiDataTable>

        <UiDialog v-model:open="confirmOpen" title="テンプレートを削除">
            <p class="text-sm text-brand-text-muted">
                <span class="font-medium text-brand-text">{{ target?.name }}</span> を削除します。元に戻せません。
            </p>
            <p v-if="target?.users_count" class="mt-2 text-sm text-brand-text-muted">
                このテンプレートから付けた人が {{ target.users_count }}人います。その人たちの権限は変わりません（「どのテンプレートか」の控えだけ外れます）。
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="confirmOpen = false">キャンセル</UiButton>
                <UiButton variant="danger" :loading="deleting" @click="confirmDelete">削除する</UiButton>
            </template>
        </UiDialog>
    </AdminLayout>
</template>

<script setup>
import { ref } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { UiPageHeader, UiButton, UiDataTable, UiDialog } from '@/Components/UI';
import { Plus, Pencil, Trash2 } from 'lucide-vue-next';

defineProps({
    templates: { type: Array, default: () => [] },
});

const columns = [
    { key: 'sort_order',  label: '並び',       width: '70px' },
    { key: 'name',        label: '名前',       width: '280px' },
    { key: 'permissions', label: '権限' },
    { key: 'users_count', label: '付けた人数', width: '110px', align: 'right' },
    { key: 'actions',     label: '',           align: 'right', width: '100px', noLink: true },
];

const confirmOpen = ref(false);
const target = ref(null);
const deleting = ref(false);

const askDelete = (t) => {
    target.value = t;
    confirmOpen.value = true;
};

const confirmDelete = () => {
    if (!target.value) return;
    deleting.value = true;
    router.delete(route('admin.permission-templates.destroy', target.value.id), {
        onFinish: () => {
            deleting.value = false;
            confirmOpen.value = false;
            target.value = null;
        },
    });
};
</script>
