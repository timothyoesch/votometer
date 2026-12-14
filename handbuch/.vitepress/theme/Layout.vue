<script setup lang="ts">
import DefaultTheme from 'vitepress/theme';

// The app lives outside the handbook's base, so this is a plain link.
const { Layout } = DefaultTheme;
</script>

<template>
    <Layout>
        <template #nav-bar-content-after>
            <a class="app-link" href="/dashboard" target="_self">Zur App</a>
        </template>
    </Layout>
</template>

<style scoped>
.app-link {
    margin-left: 16px;
    padding: 4px 12px;
    border-radius: 6px;
    background: var(--vp-c-brand-1);
    color: var(--vp-c-white);
    font-size: 14px;
    font-weight: 500;
    line-height: 24px;
    white-space: nowrap;
}

.app-link:hover {
    background: var(--vp-c-brand-2);
}
</style>
