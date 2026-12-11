<template>
  <section v-if="list.groupHistory && list.groupHistory.length" class="built-from">
    <h3>{{ t('yet_another_shopping_list', 'Built from') }}</h3>
    <ul>
      <li v-for="entry in list.groupHistory" :key="entry.entryId">
        <span class="name">{{ entry.groupNameAtAdd }}</span>
        <span class="time" :title="entry.addedAt">{{ formatDate(entry.addedAt) }}</span>
        <button class="btn tiny" @click="$emit('re-add', entry.entryId)">
          {{ t('yet_another_shopping_list', 'Re-add') }}
        </button>
      </li>
    </ul>
  </section>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'

export default {
  name: 'BuiltFrom',
  props: {
    list: { type: Object, required: true },
  },
  emits: ['re-add', 'error'],
  methods: {
    t,
    formatDate(iso) {
      try {
        return new Date(iso).toLocaleString()
      } catch {
        return iso
      }
    },
  },
}
</script>

<style scoped>
.built-from {
  border: 1px solid var(--color-border, rgba(0, 0, 0, 0.1));
  border-radius: var(--border-radius-large, 8px);
  padding: 8px 12px;
  margin-bottom: 16px;
}
.built-from h3 { margin: 0 0 8px; font-size: 1em; }
.built-from ul { list-style: none; margin: 0; padding: 0; }
.built-from li {
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 4px 0;
}
.built-from .time { color: var(--color-text-lighter); font-size: 0.85em; flex: 1; }
.btn {
  padding: 4px 10px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border, rgba(0, 0, 0, 0.1));
  background: transparent;
  color: var(--color-main-text);
  cursor: pointer;
}
.btn.tiny { padding: 2px 8px; }
</style>