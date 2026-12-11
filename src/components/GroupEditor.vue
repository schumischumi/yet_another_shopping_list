<template>
  <form class="editor" @submit.prevent="save">
    <h3>{{ group.id ? t('yet_another_shopping_list', 'Edit group') : t('yet_another_shopping_list', 'New group') }}</h3>
    <input v-model="name" :placeholder="t('yet_another_shopping_list', 'Group name')" required />

    <table class="items">
      <tr v-for="(item, index) in items" :key="index">
        <td><input v-model="item.qty" :placeholder="t('yet_another_shopping_list', 'Qty')" /></td>
        <td><input v-model="item.name" :placeholder="t('yet_another_shopping_list', 'Item name')" /></td>
        <td><button type="button" class="btn tiny" @click="items.splice(index, 1)">✕</button></td>
      </tr>
    </table>
    <button type="button" class="btn" @click="items.push({ qty: '', name: '' })">
      {{ t('yet_another_shopping_list', 'Add item') }}
    </button>

    <div class="actions">
      <button type="submit" class="btn primary">{{ t('yet_another_shopping_list', 'Save') }}</button>
      <button type="button" class="btn" @click="$emit('cancel')">
        {{ t('yet_another_shopping_list', 'Cancel') }}
      </button>
    </div>
  </form>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'

export default {
  name: 'GroupEditor',
  props: {
    group: { type: Object, required: true },
  },
  emits: ['save', 'cancel', 'error'],
  data() {
    return {
      name: this.group.name || '',
      items: (this.group.items || []).map((i) => ({ ...i })),
    }
  },
  methods: {
    t,
    save() {
      const clean = this.items.filter((i) => (i.name || '').trim() !== '')
      this.$emit('save', { name: this.name.trim(), items: clean })
    },
  },
}
</script>

<style scoped>
.editor {
  border: 1px solid var(--color-border-dark, #ccc);
  border-radius: var(--border-radius-large, 8px);
  padding: 12px;
  background: var(--color-main-background);
}
.editor h3 { margin: 0 0 8px; }
.editor input {
  padding: 8px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.editor > input { width: 100%; margin-bottom: 8px; }
.items td { padding: 2px; }
.items input { width: 100%; }
.actions { display: flex; gap: 8px; margin-top: 8px; }
.btn {
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-background-hover, #f5f5f5);
  color: var(--color-main-text);
  cursor: pointer;
}
.btn.primary { background: var(--color-primary-element); color: var(--color-primary-element-text, #fff); border-color: transparent; }
.btn.tiny { padding: 2px 8px; }
</style>