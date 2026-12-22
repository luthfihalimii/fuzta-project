<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import Input from '@/components/Input.vue';
import Button from '@/components/Button.vue';
import { formatJakartaDate as date } from '@/lib/date';
import { formatRupiah } from '@/lib/money';
import type { BranchOption } from '@/lib/order';

const props = defineProps<{
    branch: number;
    branches: BranchOption[];
    today: string;
    warning: string;
    ingredients: {
        id: number;
        name: string;
        code: string;
        quantity: number;
        used: number;
        other_usage: number;
    }[];
    lots: {
        origin_id: number;
        ingredient_id: number;
        batch_code: string | null;
        expires_on: string | null;
        remaining: number;
    }[];
    counts: {
        ingredient_id: number;
        note: string | null;
        difference: number;
        frequency: number;
    }[];
    runs: {
        id: number;
        batch_code: string;
        ingredient_id: number;
        output_quantity: number;
        waste: number;
        cost: number | null;
    }[];
}>();
const branchId = ref(props.branch);
const labels = computed(
    () =>
        new Map(
            props.ingredients.map((i) => [i.id, i.name + ' (' + i.code + ')']),
        ),
);
const due = computed(() =>
    props.lots.filter((l) => l.expires_on && l.expires_on <= props.warning),
);
const expired = computed(
    () =>
        due.value.filter((l) => l.expires_on && l.expires_on < props.today)
            .length,
);
const field =
    'block min-h-12 w-full rounded-xl border border-field-line bg-white px-3 text-base';
const form = useForm({
    branch_id: props.branch,
    ingredient_id: '',
    batch_code: '',
    expires_on: '',
    output_quantity: '',
    waste: 0,
    inputs: [{ ingredient_id: '', quantity: 1 }],
});
function save() {
    form.post('/admin/stock/production', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>
<template>
    <Head title="Batch dan produksi" />
    <StaffLayout>
        <div
            class="mx-auto max-w-5xl space-y-5 wrap-anywhere [&_button]:text-base [&_label]:min-w-0 [&_label>span]:text-base [&_summary]:cursor-pointer [&_summary]:py-4 [&_summary]:text-lg [&_summary]:font-semibold [&_summary]:text-brand [&_summary:hover]:underline"
        >
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <Link
                        href="/admin/stock/ingredients"
                        class="text-base text-brand"
                        >Persediaan</Link
                    >
                    <h1 class="text-2xl font-bold">Batch dan produksi</h1>
                </div>
                <label class="w-full text-base font-semibold sm:w-auto"
                    >Cabang<select
                        v-model="branchId"
                        :class="field"
                        @change="
                            router.get('/admin/stock/production', {
                                branch: branchId,
                            })
                        "
                    >
                        <option v-for="b in branches" :key="b.id" :value="b.id">
                            {{ b.name }}
                        </option>
                    </select></label
                >
            </header>
            <section
                class="rounded-2xl border border-line bg-white px-4 sm:px-6"
            >
                <div v-if="due.length" role="status" class="pt-4">
                    <p v-if="expired" class="font-bold text-danger">
                        Pisahkan {{ expired }} batch yang sudah kedaluwarsa.
                    </p>
                    <p v-if="due.length > expired" class="font-semibold">
                        {{ due.length - expired }} batch mencapai batas pakai
                        dalam 7 hari.
                    </p>
                </div>
                <details :open="due.length > 0">
                    <summary>
                        Urutan pemakaian bahan ({{ lots.length }} batch)
                    </summary>
                    <p class="pb-3" v-if="!lots.length">
                        Belum ada batch tersisa. Isi nomor batch dan tanggal
                        kedaluwarsa saat menerima bahan.
                    </p>
                    <p v-else class="pb-3 text-muted">
                        Pakai bahan dengan tanggal terdekat lebih dulu. Stok
                        lama tanpa nomor batch tetap masuk dalam saldo.
                    </p>
                    <div
                        class="max-h-80 overflow-y-auto"
                        tabindex="0"
                        v-if="lots.length"
                        aria-label="Daftar bahan"
                    >
                        <div
                            v-for="l in lots"
                            :key="l.origin_id"
                            class="flex flex-wrap justify-between gap-2 border-t border-line py-3"
                        >
                            <div>
                                <strong
                                    >{{ labels.get(l.ingredient_id) }} · Sisa
                                    {{ l.remaining }}</strong
                                >
                                <p>Batch {{ l.batch_code || 'tanpa kode' }}</p>
                            </div>
                            <p
                                :class="
                                    l.expires_on && l.expires_on <= warning
                                        ? 'font-bold text-danger'
                                        : ''
                                "
                            >
                                {{
                                    l.expires_on
                                        ? (l.expires_on < today
                                              ? 'Kedaluwarsa sejak '
                                              : 'Batas pakai ') +
                                          date(l.expires_on)
                                        : 'Tanggal belum dicatat'
                                }}
                            </p>
                        </div>
                    </div>
                </details>
            </section>
            <form
                class="space-y-4 rounded-2xl border border-line bg-white p-5"
                @submit.prevent="save"
            >
                <h2 class="text-xl font-semibold">
                    Catat produksi adonan atau bahan lain
                </h2>
                <fieldset class="space-y-3">
                    <legend class="font-semibold">1. Bahan yang dipakai</legend>
                    <p class="text-muted">
                        Isi jumlah sesuai satuan di samping nama bahan.
                    </p>
                    <div
                        v-for="(line, index) in form.inputs"
                        :key="index"
                        class="grid grid-cols-1 items-end gap-3 sm:grid-cols-[2fr_1fr_auto]"
                    >
                        <label class="text-base font-medium"
                            >Bahan baku {{ index + 1
                            }}<select
                                required
                                v-model="line.ingredient_id"
                                :class="field"
                            >
                                <option value="">Pilih bahan</option>
                                <option
                                    v-for="i in ingredients"
                                    :key="i.id"
                                    :value="i.id"
                                >
                                    {{ labels.get(i.id) }}
                                </option>
                            </select></label
                        >
                        <Input
                            type="number"
                            min="1"
                            required
                            label="Jumlah terpakai"
                            v-model="line.quantity"
                        />
                        <Button
                            variant="secondary"
                            type="button"
                            v-if="form.inputs.length > 1"
                            @click="form.inputs.splice(index, 1)"
                            >Hapus bahan</Button
                        >
                    </div>
                    <Button
                        variant="secondary"
                        type="button"
                        @click="
                            form.inputs.push({ ingredient_id: '', quantity: 1 })
                        "
                        >Tambah bahan baku</Button
                    >
                </fieldset>
                <fieldset class="space-y-3 border-t border-line">
                    <legend class="pr-3 font-semibold">
                        2. Hasil produksi
                    </legend>
                    <p class="text-muted">
                        Hanya hasil yang bisa dipakai yang masuk stok. Gunakan
                        hasil ini di resep pizza agar bahan baku tidak dihitung
                        dua kali.
                    </p>
                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <label class="text-base font-medium"
                            >Bahan hasil produksi<select
                                v-model="form.ingredient_id"
                                required
                                :class="field"
                            >
                                <option value="">Pilih hasil</option>
                                <option
                                    v-for="i in ingredients"
                                    :key="i.id"
                                    :value="i.id"
                                >
                                    {{ labels.get(i.id) }}
                                </option>
                            </select></label
                        >
                        <Input
                            label="Jumlah yang masuk stok"
                            required
                            type="number"
                            min="1"
                            v-model="form.output_quantity"
                        />
                        <Input
                            label="Jumlah rusak"
                            required
                            type="number"
                            min="0"
                            v-model="form.waste"
                        />
                        <Input
                            label="Nomor batch baru"
                            required
                            v-model="form.batch_code"
                        />
                        <Input
                            label="Kedaluwarsa"
                            required
                            type="date"
                            :min="today"
                            v-model="form.expires_on"
                        />
                    </div>
                </fieldset>
                <p
                    v-for="error in form.errors"
                    :key="error"
                    class="text-danger"
                    role="alert"
                >
                    {{ error }}
                </p>
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Menyimpan…' : 'Simpan produksi'
                }}</Button>
                <span
                    v-if="form.recentlySuccessful"
                    role="status"
                    class="text-success"
                >
                    Produksi tercatat.</span
                >
            </form>
            <section
                class="divide-y divide-line rounded-2xl border border-line bg-white px-4 sm:px-6"
            >
                <details>
                    <summary>Riwayat produksi</summary>
                    <p v-if="!runs.length" class="mt-2 text-muted">
                        Belum ada produksi.
                    </p>
                    <p
                        v-for="r in runs"
                        :key="r.id"
                        class="border-b border-line py-3 text-base"
                    >
                        {{ r.batch_code }} · {{ labels.get(r.ingredient_id) }} ·
                        Hasil {{ r.output_quantity }} · Rusak {{ r.waste }} ·
                        {{
                            r.cost === null
                                ? 'Biaya belum lengkap'
                                : formatRupiah(r.cost)
                        }}
                    </p>
                </details>
                <details>
                    <summary>Pemakaian dan selisih stok selama 30 hari</summary>
                    <p class="mb-3 text-muted">
                        Selisih adalah jumlah yang dihitung petugas dikurangi
                        catatan sistem saat stok diperiksa.
                    </p>
                    <div
                        v-for="i in ingredients"
                        :key="i.id"
                        class="border-t border-line py-3"
                    >
                        <strong
                            >{{ labels.get(i.id) }} · Stok sekarang
                            {{ i.quantity }}</strong
                        >
                        <p>
                            Dipakai untuk pesanan {{ i.used }} · Produksi dan
                            rusak {{ i.other_usage }}
                        </p>
                        <p
                            v-for="c in counts.filter(
                                (c) => c.ingredient_id === i.id,
                            )"
                            :key="c.note ?? ''"
                        >
                            Selisih {{ c.difference }} ·
                            {{ c.note || 'Tanpa alasan' }} ({{ c.frequency }}
                            kali)
                        </p>
                    </div>
                </details>
            </section>
        </div></StaffLayout
    >
</template>
