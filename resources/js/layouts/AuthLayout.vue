<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

const {
    title = '',
    description = '',
    illustration = 'login',
} = defineProps<{
    title?: string;
    description?: string;
    illustration?: 'login' | 'register' | 'forgot' | 'reset';
}>();
</script>

<template>
    <AuthLayout
        :title="title"
        :description="description"
        :illustration="illustration"
    >
        <slot />
    </AuthLayout>
</template>
