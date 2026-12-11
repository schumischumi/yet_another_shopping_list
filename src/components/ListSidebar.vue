<template>
  <div class="sidebar">
    <div class="sidebar-scroll">
      <ul class="lists">
        <li
          v-for="list in lists"
          :key="list.id"
          class="list-row"
          :class="{ active: list.id === selectedId }"
          tabindex="0"
          @click="$emit('update:selected-id', list.id)"
          @keyup.enter="$emit('update:selected-id', list.id)"
        >
          <span class="name">{{ list.name }}</span>
          <span class="badge">
            {{ t('yet_another_shopping_list', '{n} items', { n: list.items ? list.items.length : 0 }) }}
          </span>
          <button
            class="delete"
            :title="t('yet_another_shopping_list', 'Delete list')"
            @click.stop="removeList(list)"
          >✕</button>
        </li>
      </ul>
      <p v-if="!lists.length" class="empty">
        {{ t('yet_another_shopping_list', 'No lists yet') }}
      </p>
    </div>

    <div class="sidebar-footer">
      <div class="new-list">
        <input
          v-model="newListName"
          :placeholder="t('yet_another_shopping_list', 'New list name')"
          @keyup.enter="createNewList"
        />
        <button
          class="btn add"
          :title="t('yet_another_shopping_list', 'Add list')"
          @click="createNewList"
        >＋</button>
      </div>
      <button class="settings-row" @click="$emit('open-settings')">
        <span class="icon" aria-hidden="true">⚙</span>
        {{ t('yet_another_shopping_list', 'Shopping list settings') }}
      </button>
    </div>
  </div>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'
import { createList, deleteList } from '../api'

export default {
  name: 'ListSidebar',
  props: {
    lists: { type: Array, default: () => [] },
    selectedId: { type: String, default: null },
  },
  emits: ['update:selected-id', 'refresh', 'error', 'open-settings'],
  data() {
    return {
      newListName: '',
    }
  },
  methods: {
    t,
    errText(e) {
      return e?.response?.data?.error || String(e)
    },
    async createNewList() {
      const name = this.newListName.trim()
      if (!name) {
        return
      }
      try {
        const list = await createList(name)
        this.newListName = ''
        this.$emit('update:selected-id', list.id)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async removeList(list) {
      if (!confirm(this.t('yet_another_shopping_list', 'Delete this list?'))) {
        return
      }
      try {
        await deleteList(list.id)
        if (list.id === this.selectedId) {
          this.$emit('update:selected-id', null)
        }
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
  },
}
</script>

<style scoped>
/* Translucent sidebar over the NC body, like the Notes app. The translucent
   main-background variable is theme-aware (white in light, dark in dark mode);
   color-mix scales its alpha to ~0.8 so the blue body shows through in light
   mode exactly as specified, and dark mode gets a proper dark pane. */
.sidebar {
  height: 100%;
  min-height: 0;
  display: flex;
  flex-direction: column;
  background: color-mix(in srgb, var(--color-main-background-translucent, rgba(255, 255, 255, 0.8)) 82%, transparent);
}
.sidebar-scroll {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  padding: 10px 8px;
}
.lists {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 2px;
}
.list-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  border-radius: var(--border-radius-large, 8px);
  /* Reserve the accent lane so active rows don't shift the text. */
  border-left: 3px solid transparent;
  cursor: pointer;
  color: var(--color-main-text);
}
.list-row:hover {
  background: var(--color-background-hover, rgba(0, 0, 0, 0.05));
}
.list-row.active {
  /* Light primary tint so the selection reads on the translucent sidebar. */
  background: color-mix(in srgb, var(--color-primary-element) 10%, transparent);
  border-left-color: var(--color-primary-element);
  font-weight: 600;
}
.list-row .name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.badge {
  flex-shrink: 0;
  font-size: 0.8em;
  padding: 2px 8px;
  border-radius: 10px;
  /* Muted neutral pill like the Notes app — not a saturated primary chip. */
  background: var(--color-background-hover, rgba(0, 0, 0, 0.05));
  color: var(--color-text-lighter);
}
.list-row .delete {
  display: none;
  flex-shrink: 0;
  border: none;
  background: transparent;
  cursor: pointer;
  color: var(--color-text-lighter);
  padding: 2px 6px;
  border-radius: var(--border-radius-pill, 8px);
  font-size: 0.9em;
}
.list-row:hover .delete,
.list-row.active .delete {
  display: inline-block;
}
.list-row .delete:hover {
  color: var(--color-error-text, #e02424);
}
.empty {
  color: var(--color-text-lighter);
  padding: 4px 12px;
}

.sidebar-footer {
  flex-shrink: 0;
  padding: 10px;
  display: grid;
  gap: 6px;
}
.new-list {
  display: flex;
  gap: 6px;
}
.new-list input {
  flex: 1;
  min-width: 0;
  padding: 8px 10px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.new-list .add {
  flex-shrink: 0;
  width: 38px;
  border-radius: var(--border-radius-large, 8px);
  border: none;
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  font-size: 1.1em;
  cursor: pointer;
}
.new-list .add:hover {
  background: var(--color-primary-element-hover);
}
.settings-row {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 10px 12px;
  border: none;
  background: transparent;
  cursor: pointer;
  color: var(--color-main-text);
  border-radius: var(--border-radius-large, 8px);
  text-align: left;
  font-size: 1em;
}
.settings-row:hover {
  background: var(--color-background-hover, rgba(0, 0, 0, 0.05));
}
.settings-row .icon {
  font-size: 1.1em;
  color: var(--color-text-lighter);
}
</style>