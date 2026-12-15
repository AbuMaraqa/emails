<script setup lang="ts">
defineProps<{ name: string; email: string; avatarUrl: string; roles: string[] }>();
</script>

<template>
    <section class="flex flex-col gap-4 rounded-2xl border border-line bg-card p-5 sm:flex-row sm:items-center md:p-6">
        <img :src="avatarUrl" alt="" class="size-20 shrink-0 rounded-full border border-line bg-surface object-cover" />
        <div class="min-w-0">
            <h2 class="truncate text-xl font-semibold text-ink">{{ name }}</h2>
            <p class="truncate text-sm text-muted" dir="ltr">{{ email }}</p>
            <p v-if="roles.length" class="text-sm text-muted">{{ roles.join('، ') }}</p>
        </div>
    </section>
</template>
