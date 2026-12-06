<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import FlashMessage from '@/Components/FlashMessage.vue';
import UiVersionSwitcher from '@/Components/UI/UiVersionSwitcher.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { canSeeNav } from '@/composables/useAdminNav.js';

const page = usePage();
const showingNavigationDropdown = ref(false);
const hoveredMenu = ref(null);

// ユーザーのテーマカラーを取得（デフォルトはindigo）
const themeColor = computed(() => {
  return page.props.auth?.user?.theme_color || '#6366f1'; // indigo-500のデフォルト値
});

// CSS変数を設定
onMounted(() => {
  updateThemeColor();
});

watch(themeColor, () => {
  updateThemeColor();
});

function updateThemeColor() {
  const root = document.documentElement;
  root.style.setProperty('--theme-color', themeColor.value);
  
  // RGB値を計算（透明度用）
  const hex = themeColor.value.replace('#', '');
  const r = parseInt(hex.substring(0, 2), 16);
  const g = parseInt(hex.substring(2, 4), 16);
  const b = parseInt(hex.substring(4, 6), 16);
  root.style.setProperty('--theme-color-rgb', `${r}, ${g}, ${b}`);
  
  // rgba値を直接設定（透明度付き）
  root.style.setProperty('--theme-color-10', `rgba(${r}, ${g}, ${b}, 0.6)`);
  root.style.setProperty('--theme-color-15', `rgba(${r}, ${g}, ${b}, 0.15)`);
  root.style.setProperty('--theme-color-20', `rgba(${r}, ${g}, ${b}, 0.2)`);
  root.style.setProperty('--theme-color-50', `rgba(${r}, ${g}, ${b}, 0.5)`);
}

const menuItems = [
    {
        key: 'events',
        label: 'イベント管理',
        route: 'admin.events.index',
        subItems: [
            { label: 'イベント一覧', route: 'admin.events.index' },
            { label: 'イベント予約者一覧', route: 'admin.event-reservations.index' },
            { label: 'イベント作成', route: 'admin.events.create' },
            { label: 'API並び順', route: 'admin.events.utm-analytics-order' },
            { label: 'イベント予約者出力', route: 'admin.events.reservations-export.index', permission: 'customer.export' },
            { label: '開催会場一覧', route: 'admin.venues.index' },
            { label: 'スライドショー一覧', route: 'admin.slideshows.index' },
            { label: 'メディアライブラリ', route: 'admin.media.index' },
        ],
    },
    {
        key: 'photo-slots',
        label: '前撮り管理',
        route: 'admin.photo-slots.index',
        subItems: [
            { label: '前撮り一覧', route: 'admin.photo-slots.index' },
            { label: '前撮り枠追加', route: 'admin.photo-slots.create' },
            { label: 'スタジオ一覧', route: 'admin.photo-studios.index' },
            { label: 'スタジオ追加', route: 'admin.photo-studios.create' },
        ],
    },
    {
        key: 'customers',
        label: '顧客管理',
        route: 'admin.customers.index',
        subItems: [
            { label: '顧客一覧', route: 'admin.customers.index' },
            { label: 'LINE 連携一覧', route: 'admin.line-contacts.index' },
            { label: 'LINE 不明メッセージ', route: 'admin.line-unknown-inbox.index' },
            { label: '顧客タグ一覧', route: 'admin.customer-tags.index' },
            { label: '制約一覧', route: 'admin.constraint-templates.index' },
        ],
    },
    {
        key: 'master',
        label: 'マスタ管理',
        route: 'admin.shops.index',
        subItems: [
            { label: '店舗一覧', route: 'admin.shops.index', permission: 'shop.manage' },
            { label: '店舗作成', route: 'admin.shops.create', permission: 'shop.manage' },
            { label: 'スタッフ一覧', route: 'admin.users.index', permission: 'staff.manage' },
            { label: 'スタッフ作成', route: 'admin.users.create', permission: 'staff.manage' },
        ],
    },
    {
        key: 'activity-logs',
        label: 'ログ管理',
        route: 'admin.activity-logs.index',
        subItems: [
            { label: 'ログ一覧', route: 'admin.activity-logs.index', permission: 'log.view' },
        ],
    },
];

// 権限（auth.user.permissions）で見せる項目だけに絞る。サーバー側でも止めている（routes/web.php の can:…）
const can = (permission) => canSeeNav(page.props.auth?.user, permission);
const visibleMenuItems = computed(() => menuItems
    .map((menu) => ({ ...menu, subItems: menu.subItems.filter((item) => can(item.permission)) }))
    .filter((menu) => menu.subItems.length > 0)
    .map((menu) => ({ ...menu, route: menu.subItems.some((item) => item.route === menu.route) ? menu.route : menu.subItems[0].route })));
</script>

<template>
    <div>
        <FlashMessage />
        <div class="min-h-screen bg-gray-100">
            <nav class="bg-white border-b border-gray-100">
                <!-- Primary Navigation Menu -->
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between h-16">
                        <div class="flex">
                            <!-- Logo -->
                            <div class="shrink-0 flex items-center">
                                <Link :href="route('dashboard')">
                                    <img
                                        src="/storage/logo/logo_b.png"
                                        alt="京呉服 好一"
                                        class="block h-9 w-auto"
                                    />
                                </Link>
                            </div>

                            <!-- Navigation Links -->
                            <div class="hidden space-x-8 sm:-my-px sm:ml-10 sm:flex items-center whitespace-nowrap">
                                <NavLink :href="route('dashboard')" :active="route().current('dashboard')">
                                    ダッシュボード
                                </NavLink>
                                <div
                                    class="relative -my-px"
                                    @mouseenter="hoveredMenu = 'attendance'"
                                    @mouseleave="hoveredMenu = null"
                                >
                                    <button
                                        type="button"
                                        :class="[
                                            'inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out cursor-pointer',
                                            route().current('attendance.*') ||
                                            route().current('admin.attendance.*') ||
                                            route().current('admin.work-attributes.*')
                                                ? 'theme-active-link'
                                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:outline-none focus:text-gray-700 focus:border-gray-300'
                                        ]"
                                    >
                                        勤怠管理
                                        <svg class="ml-1 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                    <div
                                        v-if="hoveredMenu === 'attendance'"
                                        class="absolute top-full left-0 pt-1 w-48 z-50"
                                        @mouseenter="hoveredMenu = 'attendance'"
                                        @mouseleave="hoveredMenu = null"
                                    >
                                        <div class="bg-white rounded-md shadow-lg py-1 border border-gray-200">
                                            <Link
                                                :href="route('attendance.index')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('attendance.index') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                打刻
                                            </Link>
                                            <Link
                                                :href="route('attendance.history')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('attendance.history') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                勤怠履歴
                                            </Link>
                                            <Link
                                                :href="route('attendance.provisional.create')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('attendance.provisional.*') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                仮登録
                                            </Link>
                                            <Link
                                                :href="route('attendance.manual')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('attendance.manual') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                勤怠マニュアル
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.canManageAttendance"
                                                :href="route('attendance.approvals')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('attendance.approvals') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                承認依頼
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.canManageAttendance"
                                                :href="route('admin.attendance.index')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('admin.attendance.index') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                勤怠管理一覧
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.isAttendanceManager"
                                                :href="route('admin.work-attributes.index')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('admin.work-attributes.*') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                勤務属性マスタ
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.isAttendanceManager"
                                                :href="route('admin.attendance.company-calendar.index')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('admin.attendance.company-calendar.*') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                会社カレンダー
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.isAttendanceManager"
                                                :href="route('admin.attendance.payroll-settings.edit')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('admin.attendance.payroll-settings.*') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                給与計算閾値
                                            </Link>
                                            <Link
                                                v-if="$page.props.auth?.user?.isAttendanceManager"
                                                :href="route('admin.attendance.payroll-simulator.index')"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current('admin.attendance.payroll-simulator.*') ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                給与計算シミュレーター
                                            </Link>
                                        </div>
                                    </div>
                                </div>
                                <div
                                    v-for="menu in visibleMenuItems"
                                    :key="menu.key"
                                    class="relative -my-px"
                                    @mouseenter="hoveredMenu = menu.key"
                                    @mouseleave="hoveredMenu = null"
                                >
                                    <button
                                        v-if="menu.subItems.length > 0"
                                        type="button"
                                        :class="[
                                            'inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out cursor-pointer',
                                            route().current(menu.route.replace('.index', '.*')) ||
                                            (menu.key === 'master' && (route().current('admin.shops.*') || route().current('admin.users.*'))) ||
                                            (menu.key === 'customers' && (route().current('admin.customer-tags.*') || route().current('admin.constraint-templates.*') || route().current('admin.line-unknown-inbox.*'))) ||
                                            (menu.key === 'events' && (route().current('admin.venues.*') || route().current('admin.slideshows.*') || route().current('admin.media.*')))
                                                ? 'theme-active-link'
                                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:outline-none focus:text-gray-700 focus:border-gray-300'
                                        ]"
                                        @click="hoveredMenu = menu.key"
                                    >
                                        {{ menu.label }}
                                        <svg
                                            class="ml-1 h-4 w-4"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M19 9l-7 7-7-7"
                                            />
                                        </svg>
                                    </button>
                                    <Link
                                        v-else
                                        :href="route(menu.route)"
                                        :class="[
                                            'inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out',
                                            route().current(menu.route.replace('.index', '.*')) ||
                                            (menu.key === 'master' && (route().current('admin.shops.*') || route().current('admin.users.*'))) ||
                                            (menu.key === 'customers' && (route().current('admin.customer-tags.*') || route().current('admin.constraint-templates.*') || route().current('admin.line-unknown-inbox.*'))) ||
                                            (menu.key === 'events' && (route().current('admin.venues.*') || route().current('admin.slideshows.*') || route().current('admin.media.*')))
                                                ? 'theme-active-link'
                                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:outline-none focus:text-gray-700 focus:border-gray-300'
                                        ]"
                                    >
                                        {{ menu.label }}
                                    </Link>
                                    <!-- サブナビゲーション -->
                                    <div
                                        v-if="hoveredMenu === menu.key && menu.subItems.length > 0"
                                        class="absolute top-full left-0 pt-1 w-48 z-50"
                                        @mouseenter="hoveredMenu = menu.key"
                                        @mouseleave="hoveredMenu = null"
                                    >
                                        <div class="bg-white rounded-md shadow-lg py-1 border border-gray-200">
                                            <Link
                                                v-for="subItem in menu.subItems"
                                                :key="subItem.route"
                                                :href="route(subItem.route)"
                                                :class="[
                                                    'block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 transition-colors',
                                                    route().current(subItem.route) ? 'theme-active-sub-link' : ''
                                                ]"
                                            >
                                                {{ subItem.label }}
                                            </Link>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="hidden sm:flex sm:items-center sm:ml-6">
                            <!-- UI Version Switcher（端末ごと） -->
                            <UiVersionSwitcher variant="compact" />
                            <!-- Settings Dropdown -->
                            <div class="ml-3 relative">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <span class="inline-flex rounded-md">
                                            <button
                                                type="button"
                                                class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150 whitespace-nowrap"
                                            >
                                                {{ $page.props.auth.user.name }}

                                                <svg
                                                    class="ml-2 -mr-0.5 h-4 w-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                >
                                                    <path
                                                        fill-rule="evenodd"
                                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                        clip-rule="evenodd"
                                                    />
                                                </svg>
                                            </button>
                                        </span>
                                    </template>

                                    <template #content>
                                        <DropdownLink :href="route('profile.edit')"> Profile </DropdownLink>
                                        <DropdownLink :href="route('logout')" method="post" as="button">
                                            Log Out
                                        </DropdownLink>
                                    </template>
                                </Dropdown>
                            </div>
                        </div>

                        <!-- Hamburger -->
                        <div class="-mr-2 flex items-center sm:hidden">
                            <button
                                @click="showingNavigationDropdown = !showingNavigationDropdown"
                                class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out"
                            >
                                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path
                                        :class="{
                                            hidden: showingNavigationDropdown,
                                            'inline-flex': !showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                    <path
                                        :class="{
                                            hidden: !showingNavigationDropdown,
                                            'inline-flex': showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Responsive Navigation Menu -->
                <div
                    :class="{ block: showingNavigationDropdown, hidden: !showingNavigationDropdown }"
                    class="sm:hidden"
                >
                    <div class="pt-2 pb-3 space-y-1">
                        <ResponsiveNavLink :href="route('dashboard')" :active="route().current('dashboard')">
                            ダッシュボード
                        </ResponsiveNavLink>
                        <div class="px-4 py-2 text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            勤怠管理
                        </div>
                        <ResponsiveNavLink :href="route('attendance.index')" :active="route().current('attendance.index')" class="pl-8">
                            打刻
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('attendance.history')" :active="route().current('attendance.history')" class="pl-8">
                            勤怠履歴
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('attendance.provisional.create')" :active="route().current('attendance.provisional.*')" class="pl-8">
                            仮登録
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('attendance.manual')" :active="route().current('attendance.manual')" class="pl-8">
                            勤怠マニュアル
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="$page.props.auth?.user?.canManageAttendance" :href="route('attendance.approvals')" :active="route().current('attendance.approvals')" class="pl-8">
                            承認依頼
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="$page.props.auth?.user?.canManageAttendance" :href="route('admin.attendance.index')" :active="route().current('admin.attendance.index')" class="pl-8">
                            勤怠管理一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth?.user?.isAttendanceManager"
                            :href="route('admin.work-attributes.index')"
                            :active="route().current('admin.work-attributes.*')"
                            class="pl-8"
                        >
                            勤務属性マスタ
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth?.user?.isAttendanceManager"
                            :href="route('admin.attendance.company-calendar.index')"
                            :active="route().current('admin.attendance.company-calendar.*')"
                            class="pl-8"
                        >
                            会社カレンダー
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth?.user?.isAttendanceManager"
                            :href="route('admin.attendance.payroll-settings.edit')"
                            :active="route().current('admin.attendance.payroll-settings.*')"
                            class="pl-8"
                        >
                            給与計算閾値
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth?.user?.isAttendanceManager"
                            :href="route('admin.attendance.payroll-simulator.index')"
                            :active="route().current('admin.attendance.payroll-simulator.*')"
                            class="pl-8"
                        >
                            給与計算シミュレーター
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.events.index')" :active="route().current('admin.events.*') && !route().current('admin.venues.*') && !route().current('admin.slideshows.*') && !route().current('admin.media.*')">
                            イベント管理
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.events.index')" :active="route().current('admin.events.index')" class="pl-8">
                            イベント一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.event-reservations.index')" :active="route().current('admin.event-reservations.*')" class="pl-8">
                            イベント予約者一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.events.create')" :active="route().current('admin.events.create')" class="pl-8">
                            イベント作成
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.events.utm-analytics-order')" :active="route().current('admin.events.utm-analytics-order')" class="pl-8">
                            API並び順
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="can('customer.export')" :href="route('admin.events.reservations-export.index')" :active="route().current('admin.events.reservations-export.*')" class="pl-8">
                            イベント予約者出力
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.venues.index')" :active="route().current('admin.venues.*')" class="pl-8">
                            開催会場一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.slideshows.index')" :active="route().current('admin.slideshows.*')" class="pl-8">
                            スライドショー一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.media.index')" :active="route().current('admin.media.*')" class="pl-8">
                            メディアライブラリ
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.photo-slots.index')" :active="route().current('admin.photo-slots.*')">
                            前撮り管理
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.customers.index')" :active="route().current('admin.customers.*') && !route().current('admin.customer-tags.*') && !route().current('admin.constraint-templates.*')">
                            顧客一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.line-contacts.index')" :active="route().current('admin.line-contacts.*')" class="pl-8">
                            LINE 連携一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.line-unknown-inbox.index')" :active="route().current('admin.line-unknown-inbox.*')" class="pl-8">
                            LINE 不明メッセージ
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.customer-tags.index')" :active="route().current('admin.customer-tags.*')" class="pl-8">
                            顧客タグ一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('admin.constraint-templates.index')" :active="route().current('admin.constraint-templates.*')" class="pl-8">
                            制約一覧
                        </ResponsiveNavLink>
                        <div v-if="can('shop.manage') || can('staff.manage')" class="px-4 py-2 text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            マスタ管理
                        </div>
                        <ResponsiveNavLink v-if="can('shop.manage')" :href="route('admin.shops.index')" :active="route().current('admin.shops.*')" class="pl-8">
                            店舗一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="can('shop.manage')" :href="route('admin.shops.create')" :active="route().current('admin.shops.create')" class="pl-8">
                            店舗作成
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="can('staff.manage')" :href="route('admin.users.index')" :active="route().current('admin.users.*') && !route().current('admin.users.create')" class="pl-8">
                            スタッフ一覧
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="can('staff.manage')" :href="route('admin.users.create')" :active="route().current('admin.users.create')" class="pl-8">
                            スタッフ作成
                        </ResponsiveNavLink>
                        <ResponsiveNavLink v-if="can('log.view')" :href="route('admin.activity-logs.index')" :active="route().current('admin.activity-logs.*')">
                            ログ管理
                        </ResponsiveNavLink>
                    </div>

                    <!-- Responsive Settings Options -->
                    <div class="pt-4 pb-1 border-t border-gray-200">
                        <div class="px-4">
                            <div class="font-medium text-base text-gray-800">
                                {{ $page.props.auth.user.name }}
                            </div>
                            <div class="font-medium text-sm text-gray-500">{{ $page.props.auth.user.email }}</div>
                        </div>

                        <div class="mt-3 space-y-1">
                            <ResponsiveNavLink :href="route('profile.edit')"> Profile </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('logout')" method="post" as="button">
                                Log Out
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Page Heading -->
            <header class="theme-header-bg shadow theme-header-border" v-if="$slots.header">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <!-- Page Content -->
            <main>
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
/* ページヘッダーの背景色とボーダー */
.theme-header-bg {
    background-color: var(--theme-color-10);
}

.theme-header-border {
    border-top: 3px solid var(--theme-color);
}

/* テーマカラーを使用したアクティブリンクのスタイル（アンダーラインのみ） */
.theme-active-link {
    border-color: var(--theme-color) !important;
    border-bottom-width: 3px !important;
    color: rgb(17, 24, 39) !important;
    font-weight: 600;
}

.theme-active-link:focus {
    border-color: var(--theme-color) !important;
    outline: none;
}

/* テーマカラーを使用したアクティブサブリンクのスタイル（背景色のみ） */
.theme-active-sub-link {
    background-color: var(--theme-color-15) !important;
    color: rgb(55, 65, 81) !important;
    font-weight: 600;
}
</style>
