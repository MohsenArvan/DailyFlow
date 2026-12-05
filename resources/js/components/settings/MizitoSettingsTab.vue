<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Link2, RefreshCw, ShieldCheck } from 'lucide-vue-next';
import api from '@/services/api';
import { useTaskStore } from '@/stores/tasks';

type RemoteProject = { id: string; name: string };
type LocalProject = { id: number; name: string };
type Summary = {
    connected: boolean;
    source_project_id: string | null;
    source_project_name: string | null;
    local_project_id: number | null;
    last_synced_at: string | null;
};
type Counts = { created: number; updated: number; unchanged: number; skipped: number };

const endpoint = '/integrations/mizito';
const tasks = useTaskStore();
const token = ref('');
const replacingToken = ref(false);
const connected = ref(false);
const local = ref<LocalProject[]>([]);
const remote = ref<RemoteProject[]>([]);
const source = ref('');
const destination = ref<number | ''>('');
const lastSync = ref<string | null>(null);
const counts = ref<Counts | null>(null);
const busy = ref<'load' | 'test' | 'sync' | 'disconnect' | null>('load');
const issue = ref('');
const notice = ref('');
const ready = ref(false);
const canSync = computed(() => connected.value && !replacingToken.value && remote.value.some(project => project.id === source.value));
const lastTime = computed(() => lastSync.value ? new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(lastSync.value)) : '');
const numbers = new Intl.NumberFormat('fa-IR');
const inputClass = 'w-full rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100';
const buttonClass = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-50';

function apply(summary: Summary) {
    connected.value = summary.connected;
    source.value = summary.source_project_id ?? '';
    destination.value = local.value.some(project => project.id === summary.local_project_id)
        ? summary.local_project_id ?? '' : '';
    lastSync.value = summary.last_synced_at;
}

function safeError(error: unknown, fallback: string): string {
    if (typeof error !== 'object' || error === null || !('response' in error)) return fallback;
    const response = error.response as { status?: number; data?: { message?: unknown; errors?: Record<string, string[]> } } | undefined;
    if (response?.status === 429) return 'تعداد درخواست‌ها زیاد است. یک دقیقه صبر کنید و دوباره امتحان کنید.';
    const validation = Object.values(response?.data?.errors ?? {}).flat()[0];
    const message = validation ?? response?.data?.message;
    // Do not display server debug responses.
    return ([422, 502].includes(response?.status ?? 0) && typeof message === 'string') ? message : fallback;
}

async function load() {
    busy.value = 'load';
    issue.value = '';
    try {
        const { data } = await api.get<Summary & { local_projects: LocalProject[] }>(endpoint);
        local.value = data.local_projects;
        apply(data);
        remote.value = data.source_project_id ? [{ id: data.source_project_id, name: data.source_project_name ?? data.source_project_id }] : [];
        ready.value = true;
    } catch (error) {
        issue.value = safeError(error, 'تنظیمات اتصال بارگذاری نشد.');
    } finally {
        busy.value = null;
    }
}

function toggleTokenForm() {
    token.value = '';
    replacingToken.value = !replacingToken.value;
    issue.value = '';
}

async function testConnection(useSaved = false) {
    const raw = useSaved ? '' : token.value.trim();
    if (busy.value || (useSaved ? !connected.value : !raw)) return;
    const previousSource = source.value;
    const previousDestination = destination.value;
    busy.value = 'test';
    issue.value = '';
    notice.value = '';
    counts.value = null;
    try {
        const { data } = await api.post<Summary & { projects: RemoteProject[] }>(endpoint + '/test', useSaved ? {} : { mizito_token: raw });
        token.value = '';
        replacingToken.value = false;
        remote.value = data.projects;
        apply(data);
        if (useSaved) {
            destination.value = previousDestination;
            if (remote.value.some(project => project.id === previousSource)) {
                source.value = previousSource;
            }
        }
        if (!remote.value.some(project => project.id === source.value)) {
            source.value = remote.value.length === 1 ? remote.value[0].id : '';
        }
        notice.value = remote.value.length
            ? 'اتصال تست شد. پروژه‌ها آمادهٔ انتخاب‌اند.'
            : 'اتصال تست شد، ولی پروژه‌ای در این میزکار پیدا نشد.';
    } catch (error) {
        issue.value = safeError(error, 'تست اتصال انجام نشد.');
    } finally {
        busy.value = null;
    }
}

async function sync() {
    if (busy.value || !canSync.value) return;
    busy.value = 'sync';
    issue.value = '';
    notice.value = '';
    counts.value = null;
    try {
        const { data } = await api.post<Summary & { counts: Counts }>(endpoint + '/sync', {
            source_project_id: source.value,
            local_project_id: destination.value || null,
        });
        apply(data);
        counts.value = data.counts;
        notice.value = 'همگام‌سازی انجام شد.';
        void tasks.fetchCounts();
    } catch (error) {
        issue.value = safeError(error, 'همگام‌سازی انجام نشد.');
    } finally {
        busy.value = null;
    }
}

async function disconnect() {
    if (busy.value || !connected.value) return;
    busy.value = 'disconnect';
    issue.value = '';
    notice.value = '';
    try {
        await api.delete(endpoint);
        apply({ connected: false, source_project_id: null, source_project_name: null, local_project_id: null, last_synced_at: null });
        token.value = '';
        replacingToken.value = false;
        remote.value = [];
        counts.value = null;
        notice.value = 'اتصال قطع شد. تسک‌های واردشده حذف نشدند.';
    } catch (error) {
        issue.value = safeError(error, 'قطع اتصال انجام نشد.');
    } finally {
        busy.value = null;
    }
}

onMounted(load);
</script>

<template>
    <section dir="rtl" aria-labelledby="mizito-heading" class="space-y-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-600/10 text-brand-700 dark:text-brand-300">
                    <Link2 aria-hidden="true" class="h-5 w-5" />
                </span>
                <div>
                    <h3 id="mizito-heading" class="text-base font-bold text-zinc-900 dark:text-zinc-100">اتصال میزیتو</h3>
                    <p class="mt-1 text-sm leading-6 text-zinc-600 dark:text-zinc-400">تسک‌های باز یک پروژه را از میزیتو به DailyFlow بیاورید.</p>
                </div>
            </div>
            <span v-if="ready" class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                {{ connected ? 'اتصال ذخیره شده' : 'بدون اتصال' }}
            </span>
        </header>

        <p v-if="issue" role="alert" class="rounded-xl border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-200">{{ issue }}</p>
        <p v-if="notice" role="status" class="rounded-xl bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">{{ notice }}</p>
        <p v-if="busy === 'load'" role="status" class="text-sm text-zinc-600 dark:text-zinc-400">در حال بارگذاری تنظیمات…</p>
        <button v-else-if="!ready" type="button" :class="buttonClass" class="border border-zinc-300 dark:border-zinc-700" @click="load">تلاش دوباره</button>

        <template v-if="ready">
            <div v-if="connected" class="flex flex-wrap gap-2">
                <button type="button" :disabled="!!busy || replacingToken" :class="buttonClass"
                    class="border border-zinc-300 dark:border-zinc-700" @click="testConnection(true)">
                    {{ busy === 'test' && !replacingToken ? 'در حال بررسی…' : 'بررسی مجدد اتصال' }}
                </button>
                <button type="button" :disabled="!!busy" :aria-expanded="replacingToken" :class="buttonClass"
                    class="border border-zinc-300 dark:border-zinc-700" @click="toggleTokenForm">
                    {{ replacingToken ? 'انصراف از تعویض' : 'تعویض توکن' }}
                </button>
            </div>
            <form v-if="!connected || replacingToken" class="space-y-3" @submit.prevent="testConnection()">
                <label for="mizito-session-token" class="block text-sm font-semibold">توکن نشست میزیتو</label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="mizito-session-token" v-model="token" type="password" dir="ltr" spellcheck="false"
                        autocapitalize="off" autocomplete="off" maxlength="4096" aria-describedby="mizito-token-help"
                        :class="inputClass" :disabled="!!busy" :placeholder="connected ? 'برای تعویض، توکن تازه وارد کنید' : '••••••••••••••••'" />
                    <button type="submit" :disabled="!!busy || !token.trim()" :class="buttonClass"
                        class="shrink-0 border border-zinc-300 dark:border-zinc-700">
                        {{ busy === 'test' ? 'در حال تست…' : 'تست اتصال' }}
                    </button>
                </div>
                <div id="mizito-token-help" class="space-y-2 text-xs leading-6 text-zinc-600 dark:text-zinc-400">
                    <p class="flex items-center gap-1.5"><ShieldCheck aria-hidden="true" class="h-4 w-4 shrink-0" />توکن فقط بعد از تست موفق، رمزگذاری و ذخیره می‌شود. آن را با کسی به اشتراک نگذارید.</p>
                    <details>
                        <summary class="cursor-pointer rounded text-brand-700 focus-visible:outline focus-visible:outline-2 dark:text-brand-300">توکن را از کجا بگیرم؟</summary>
                        <p class="mt-1">در حساب خودتان در وب‌اپ میزیتو، ابزار توسعه‌دهندهٔ مرورگر را باز کنید. در بخش Application، زیر Local Storage دامنهٔ میزیتو، مقدار کلید <code dir="ltr">token</code> را بردارید. فقط در این فرم واردش کنید.</p>
                    </details>
                </div>
            </form>

            <form v-if="connected" class="space-y-4 border-t border-zinc-200 pt-5 dark:border-zinc-800" @submit.prevent="sync">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="mizito-source-project" class="block text-sm font-semibold">پروژهٔ مبدأ در میزیتو</label>
                        <select id="mizito-source-project" v-model="source" :class="inputClass" :disabled="!!busy || !remote.length">
                            <option value="" disabled>{{ remote.length ? 'یک پروژه انتخاب کنید' : 'ابتدا اتصال را تست کنید' }}</option>
                            <option v-for="project in remote" :key="project.id" :value="project.id">{{ project.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        <label for="mizito-local-project" class="block text-sm font-semibold">مقصد تسک‌های جدید</label>
                        <select id="mizito-local-project" v-model="destination" :class="inputClass" :disabled="!!busy">
                            <option value="">ورودی DailyFlow (بدون پروژه)</option>
                            <option v-for="project in local" :key="project.id" :value="project.id">{{ project.name }}</option>
                        </select>
                    </div>
                </div>
                <p class="text-xs leading-6 text-zinc-600 dark:text-zinc-400">عنوان، توضیح و مهلت به‌روز می‌شوند. میزیتو و وضعیت تسک‌ها تغییر نمی‌کنند.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" :disabled="!!busy || !canSync" :class="buttonClass" class="bg-brand-600 text-white hover:bg-brand-700">
                        <RefreshCw aria-hidden="true" class="h-4 w-4" :class="{ 'motion-safe:animate-spin': busy === 'sync' }" />
                        {{ busy === 'sync' ? 'در حال همگام‌سازی…' : 'همگام‌سازی تسک‌ها' }}
                    </button>
                    <p v-if="lastTime" class="text-xs text-zinc-600 dark:text-zinc-400">آخرین سینک: {{ lastTime }}</p>
                </div>
                <dl v-if="counts" class="grid grid-cols-2 gap-3 rounded-xl bg-zinc-100 px-4 py-3 text-sm dark:bg-zinc-800/60 sm:grid-cols-4">
                    <div><dt>جدید</dt><dd class="font-bold">{{ numbers.format(counts.created) }}</dd></div>
                    <div><dt>به‌روز</dt><dd class="font-bold">{{ numbers.format(counts.updated) }}</dd></div>
                    <div><dt>بدون تغییر</dt><dd class="font-bold">{{ numbers.format(counts.unchanged) }}</dd></div>
                    <div><dt>ردشده</dt><dd class="font-bold">{{ numbers.format(counts.skipped) }}</dd></div>
                </dl>
            </form>
            <button v-if="connected" type="button" :disabled="!!busy" :class="buttonClass"
                class="border border-zinc-300 text-zinc-700 dark:border-zinc-700 dark:text-zinc-200" @click="disconnect">قطع اتصال</button>
        </template>
    </section>
</template>
