<script setup lang="ts">
withDefaults(
  defineProps<{
    name: string
    size?: 'sm' | 'md' | 'lg'
    filled?: boolean
  }>(),
  {
    size: 'md',
    filled: false,
  },
)
</script>

<template>
  <span
    class="material-symbols-outlined"
    :class="[
      size === 'sm' ? 'ms-sm' : size === 'lg' ? 'ms-lg' : '',
      filled ? 'ms-filled' : '',
    ]"
    aria-hidden="true"
  >
    {{ name }}
  </span>
</template>
