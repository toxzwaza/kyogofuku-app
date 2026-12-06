<template>
    <Head title="権限ごとの一覧" />

    <AdminLayout :breadcrumb="[{ label: 'マスタ' }, { label: 'スタッフ', href: route('admin.users.index') }, { label: '権限ごとの一覧' }]">
        <UiPageHeader
            title="権限ごとの一覧"
            description="権限ごとに、持っているスタッフを表示します。権限を変えるときは、スタッフの編集画面でチェックを付け外しします。"
        >
            <template #actions>
                <UiButton variant="ghost" :href="route('admin.permission-templates.index')">
                    権限テンプレート
                </UiButton>
                <UiButton variant="subtle" :href="route('admin.users.index')">
                    スタッフ一覧へ戻る
                </UiButton>
            </template>
        </UiPageHeader>

        <p class="mb-4 text-sm text-brand-text-muted">
            「システム管理者」の印がある人は、「スタッフ・権限の管理」を持つため、すべての権限を持つ扱いです。
            名前のあとの（）は、権限を付けたテンプレートです。「調整あり」は、テンプレートから人ごとに付け外ししている人です。
        </p>

        <div class="space-y-6">
            <section v-for="g in groups" :key="g.group">
                <h2 class="mb-2 text-base font-semibold text-brand-text">{{ g.group }}</h2>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <UiCard v-for="p in g.permissions" :key="p.key" variant="default" padding="md">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-medium text-brand-text">{{ p.name }}</div>
                                <div class="text-xs text-brand-text-muted">{{ p.description }}</div>
                            </div>
                            <UiBadge variant="neutral">{{ p.users.length }}人</UiBadge>
                        </div>
                        <ul v-if="p.users.length" class="mt-3 flex flex-wrap gap-2">
                            <li v-for="u in p.users" :key="u.id">
                                <Link
                                    :href="route('admin.users.edit', u.id)"
                                    class="inline-flex items-center gap-1 rounded border border-brand-border px-2 py-0.5 text-sm text-brand-text hover:bg-brand-surface-2"
                                >
                                    {{ u.name }}
                                    <span v-if="u.template_name" class="text-xs text-brand-text-muted" data-template-name>
                                        （{{ u.template_name }}<template v-if="u.template_adjusted">・調整あり</template>）
                                    </span>
                                    <UiBadge v-if="u.is_system_admin" variant="primary" size="sm">システム管理者</UiBadge>
                                </Link>
                            </li>
                        </ul>
                        <p v-else class="mt-3 text-sm text-brand-text-muted">持っている人はいません。</p>
                    </UiCard>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>

<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { UiPageHeader, UiButton, UiBadge, UiCard } from '@/Components/UI';

defineProps({
    groups: { type: Array, default: () => [] },
});
</script>
