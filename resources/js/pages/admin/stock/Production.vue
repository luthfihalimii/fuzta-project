<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import Input from '@/components/Input.vue';
import Button from '@/components/Button.vue';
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
        <div class="space-y-5">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <Link
                        href="/admin/stock/ingredients"
                        class="text-sm text-brand"
                        >Persediaan</Link
                    >
                    <h1 class="text-2xl font-bold">Batch dan produksi</h1>
                </div>
                <label class="text-sm font-semibold"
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
            <section class="rounded-2xl border border-line bg-white p-5">
                <h2 class="font-semibold">Urutan pemakaian bahan</h2>
                <p v-if="due.length" role="status" class="mt-2 text-danger">
                    {{ due.length }} batch sudah kedaluwarsa atau mencapai batas
                    pakai dalam 7 hari.
                </p>
                <p class="mt-1 text-sm text-muted">
                    Ambil batch dengan tanggal terdekat lebih dulu. Pisahkan
                    bahan yang melewati batas pakai dan catat sebagai rusak.
                    Stok lama tanpa batch tetap ada pada saldo fisik.
                </p>
                <p v-if="!lots.length" class="mt-4">Belum ada batch tersisa.</p>
                <div v-else class="overflow-x-auto">
                    <table class="mt-3 w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th>Batch</th>
                                <th>Batas pakai</th>
                                <th>Sisa fisik</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="l in lots"
                                :key="l.origin_id"
                                class="border-t border-line"
                            >
                                <td class="py-3">
                                    {{ labels.get(l.ingredient_id) }}
                                </td>
                                <td>{{ l.batch_code || 'Tanpa kode' }}</td>
                                <td
                                    :class="
                                        l.expires_on && l.expires_on <= warning
                                            ? 'font-semibold text-danger'
                                            : ''
                                    "
                                >
                                    {{ l.expires_on || 'Tidak dicatat' }}
                                    {{
                                        l.expires_on && l.expires_on < today
                                            ? ' · Kedaluwarsa'
                                            : ''
                                    }}
                                </td>
                                <td>{{ l.remaining }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <form
                class="space-y-4 rounded-2xl border border-line bg-white p-5"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">
                    Produksi adonan atau bahan setengah jadi
                </h2>
                <p class="text-sm text-muted">
                    Gunakan satuan dasar di samping nama bahan. Masukkan hasil
                    bersih yang masuk stok. Pada resep pizza gunakan hasil
                    produksi saja agar bahan baku tidak dipotong lagi.
                </p>
                <div
                    v-for="(line, index) in form.inputs"
                    :key="index"
                    class="grid items-end gap-3 sm:grid-cols-[2fr_1fr_auto]"
                >
                    <label class="text-sm font-medium"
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
                        label="Terpakai"
                        v-model="line.quantity"
                    />
                    <Button
                        variant="secondary"
                        type="button"
                        :disabled="form.inputs.length === 1"
                        @click="form.inputs.splice(index, 1)"
                        >Hapus baris</Button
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
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm font-medium"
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
                        label="Hasil bersih"
                        required
                        type="number"
                        min="1"
                        v-model="form.output_quantity"
                    />
                    <Input
                        label="Hasil rusak (di luar stok)"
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
                <p
                    v-for="error in form.errors"
                    :key="error"
                    class="text-danger"
                    role="alert"
                >
                    {{ error }}
                </p>
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Menyimpan…' : 'Konfirmasi produksi'
                }}</Button>
                <span
                    v-if="form.recentlySuccessful"
                    role="status"
                    class="text-success"
                >
                    Produksi tercatat.</span
                >
            </form>
            <section class="rounded-2xl border border-line bg-white p-5">
                <h2 class="font-semibold">Produksi terakhir</h2>
                <p v-if="!runs.length" class="mt-2 text-muted">
                    Belum ada produksi.
                </p>
                <p
                    v-for="r in runs"
                    :key="r.id"
                    class="border-b border-line py-3 text-sm"
                >
                    {{ r.batch_code }} · {{ labels.get(r.ingredient_id) }} ·
                    Hasil {{ r.output_quantity }} · Rusak {{ r.waste }} ·
                    {{
                        r.cost === null
                            ? 'Biaya belum lengkap'
                            : formatRupiah(r.cost)
                    }}
                </p>
            </section>
            <section
                class="overflow-x-auto rounded-2xl border border-line bg-white p-5"
            >
                <h2 class="font-semibold">
                    Pemakaian dan selisih opname · 30 hari
                </h2>
                <p class="mt-1 text-sm text-muted">
                    Saldo fisik saat ini mengikuti buku stok. Selisih adalah
                    hasil hitung dikurangi saldo sistem saat opname,
                    dikelompokkan menurut catatan petugas.
                </p>
                <table class="mt-4 w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th>Saldo</th>
                            <th>Resep bersih</th>
                            <th>Produksi dan rusak</th>
                            <th>Selisih dan alasan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="i in ingredients"
                            :key="i.id"
                            class="border-t border-line"
                        >
                            <td class="py-3">{{ labels.get(i.id) }}</td>
                            <td>{{ i.quantity }}</td>
                            <td>{{ i.used }}</td>
                            <td>{{ i.other_usage }}</td>
                            <td>
                                <div
                                    v-for="c in counts.filter(
                                        (c) => c.ingredient_id === i.id,
                                    )"
                                    :key="c.note ?? ''"
                                >
                                    {{ c.difference }} ·
                                    {{ c.note || 'Tanpa alasan' }} ({{
                                        c.frequency
                                    }}×)
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div></StaffLayout
    >
</template>
