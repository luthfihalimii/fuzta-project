<script setup lang="ts">
import { ref } from 'vue';
import { HttpError, postJson } from '@/lib/http';
import { formatRupiah } from '@/lib/money';
import type { SalesOverviewProps } from './SalesOverview.vue';

defineProps<Pick<SalesOverviewProps, 'branches'>>();
type Result = { answer: string } | { days: { date: string; idr: number }[] };
const mode = ref('chat');
const branch = ref<number | null>(null);
const message = ref('');
const pending = ref(false);
const result = ref<Result | null>(null);
const error = ref('');

function clear() {
    result.value = null;
    error.value = '';
}

async function submit() {
    if (pending.value) return;
    clear();
    pending.value = true;
    try {
        result.value = await postJson<Result>(
            '/admin/ai',
            mode.value === 'forecast'
                ? { mode: mode.value, branch: branch.value }
                : { mode: mode.value, message: message.value.trim() },
        );
    } catch (reason) {
        error.value =
            reason instanceof HttpError
                ? reason.firstError()
                : 'Koneksi terputus. Coba lagi.';
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <section class="border border-line p-4 sm:p-5" aria-labelledby="ai-title">
        <h2 id="ai-title" class="text-lg font-medium">Asisten AI</h2>
        <form @submit.prevent="submit">
            <fieldset
                :disabled="pending"
                class="mt-3 flex min-w-0 flex-col gap-3 sm:flex-row sm:items-end"
            >
                <label class="text-sm"
                    >Fitur
                    <select
                        v-model="mode"
                        class="mt-1 block min-h-11 w-full border border-line p-2"
                        @change="
                            message = '';
                            clear();
                        "
                    >
                        <option value="chat">Tanya asisten</option>
                        <option value="sentiment">Analisis ulasan</option>
                        <option value="forecast">Prediksi omzet 7 hari</option>
                    </select>
                </label>
                <label v-if="mode === 'forecast'" class="flex-1 text-sm"
                    >Cabang prediksi
                    <select
                        v-model="branch"
                        required
                        class="mt-1 block min-h-11 w-full border border-line p-2"
                        @change="clear"
                    >
                        <option disabled :value="null">Pilih cabang</option>
                        <option
                            v-for="item in branches"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
                <label v-else class="min-w-0 flex-1 text-sm"
                    >{{
                        mode === 'chat'
                            ? 'Pertanyaan'
                            : 'Ulasan tanpa data pribadi'
                    }}
                    <input
                        v-model="message"
                        required
                        maxlength="2000"
                        class="mt-1 block min-h-11 w-full border border-line p-2"
                        :placeholder="
                            mode === 'chat'
                                ? 'Berapa omzet hari ini?'
                                : 'Pizzanya enak dan masih hangat.'
                        "
                        @input="clear"
                    />
                </label>
                <button
                    class="min-h-11 bg-forest px-4 text-sm text-white hover:bg-brand disabled:opacity-50"
                    :disabled="mode === 'forecast' ? !branch : !message.trim()"
                >
                    {{
                        pending
                            ? 'Memproses…'
                            : mode === 'forecast'
                              ? 'Lihat prediksi'
                              : mode === 'chat'
                                ? 'Tanya'
                                : 'Analisis'
                    }}
                </button>
            </fieldset>
        </form>
        <p v-if="error" role="alert" class="mt-3 text-sm">{{ error }}</p>
        <div aria-live="polite" class="mt-3 text-sm">
            <p v-if="pending">Menunggu hasil…</p>
            <p
                v-else-if="result && 'answer' in result"
                class="break-words whitespace-pre-wrap"
            >
                {{ result.answer }}
            </p>
            <table v-else-if="result" class="w-full text-left tabular-nums">
                <caption class="pb-2 text-left">
                    Estimasi dari penjualan hingga kemarin (WIB)
                </caption>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="text-right">Prediksi omzet</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="day in result.days"
                        :key="day.date"
                        class="border-t border-line"
                    >
                        <td class="py-2">{{ day.date }}</td>
                        <td class="text-right">{{ formatRupiah(day.idr) }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-else-if="!error" class="text-muted">
                Hasil AI perlu diperiksa sebelum digunakan untuk keputusan
                bisnis.
            </p>
        </div>
    </section>
</template>
