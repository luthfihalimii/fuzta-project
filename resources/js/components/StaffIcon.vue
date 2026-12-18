<script lang="ts">
const paths = {
    overview: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
    pos: 'M5 3h14v8H5zM9 14h6M5 14l-2 4v3h18v-3l-2-4M3 18h18',
    kitchen:
        'M6 15V11a4 4 0 0 1 1-8 6 6 0 0 1 10 0 4 4 0 0 1 1 8v4zM6 18v3h12v-3',
    product: 'M3 21 9 3q9 2 12 12zM8 7q6 1 9 9M10 12h.1M8 16h.1M13 15h.1',
    stock: 'M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M8 4.5l9 5',
    sales: 'M3 21v-7h4v7zM10 21V8h4v13zM17 21V3h4v18z',
    shift: 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M12 6v6l4 2',
    staff: 'M14 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M3 20a7 6 0 0 1 14 0M17 4a4 4 0 0 1 0 8M19 15q3 1 3 5',
    branch: 'M4 11v10h16V11M2 9l3-6h14l3 6a5 5 0 0 1-7 1 5 5 0 0 1-6 0 5 5 0 0 1-7-1M9 21v-7h6v7',
    list: 'M5 3h14v18H5zM9 8h6M9 12h6M9 16h4',
    transfer: 'M3 7h17l-4-4M21 17H4l4 4',
    logout: 'M10 3H4v18h6M10 12h11l-4-4M21 12l-4 4',
    expand: 'M3 9V3h6M15 3h6v6M21 15v6h-6M9 21H3v-6',
    shrink: 'M9 3v6H3M21 9h-6V3M15 21v-6h6M3 15h6v6',
    sound: 'M3 9v6h4l5 4V5L7 9zM16 8q4 4 0 8M19 5q7 7 0 14',
    muted: 'M3 9v6h4l5 4V5L7 9zM16 10l5 5M21 10l-5 5',
    menu: 'M3 6h18M3 12h18M3 18h18',
    panel: 'M2 4h20v16H2zM9 4v16',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6',
    arrow: 'M6 18 18 6M7 6h11v11',
};
export type StaffIconName = keyof typeof paths;
</script>
<script setup lang="ts">
defineProps<{ name: StaffIconName }>();
</script>
<template>
    <svg
        aria-hidden="true"
        width="18"
        height="18"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="shrink-0"
    >
        <path :d="paths[name]" />
    </svg>
</template>
