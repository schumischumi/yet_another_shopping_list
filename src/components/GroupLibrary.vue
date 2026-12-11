<template>
  <div class="group-library">
    <div class="toolbar">
      <button class="btn primary" @click="startCreate">＋ {{ t('yet_another_shopping_list', 'New group') }}</button>
      <button class="btn" @click="openRecipePicker">
        {{ t('yet_another_shopping_list', 'Import from Cookbook') }}
      </button>
    </div>

    <div class="library-scroll">
      <div v-if="editing" class="editor-wrap">
        <GroupEditor
          :group="editing"
          @save="onSave"
          @cancel="editing = null"
          @error="$emit('error', $event)"
        />
      </div>

      <ul ref="groupList" class="groups">
      <li
        v-for="group in groups"
        :key="group.id"
        :data-id="group.id"
        class="group"
        draggable="true"
        @dragstart="onDragStart($event, group)"
      >
        <span class="grip">⠿</span>
        <div class="group-info">
          <strong>{{ group.name }}</strong>
          <span class="count">
            {{ t('yet_another_shopping_list', '{n} items', { n: group.items.length }) }}
          </span>
          <ul class="preview">
            <li v-for="item in group.items" :key="item.id">
              {{ item.qty ? item.qty + ' ' : '' }}{{ item.name }}
            </li>
          </ul>
        </div>
        <div class="group-actions">
          <button class="btn tiny" @click="edit(group)">
            {{ t('yet_another_shopping_list', 'Edit') }}
          </button>
          <button class="btn tiny danger" @click="remove(group)">
            {{ t('yet_another_shopping_list', 'Delete') }}
          </button>
          <!-- Touch fallback: HTML5 drag & drop is unreliable on touch -->
          <button class="btn tiny" @click="$emit('add-to-list', group)">
            {{ t('yet_another_shopping_list', 'Add to list') }}
          </button>
        </div>
      </li>
    </ul>

      <p v-if="!groups.length && !editing" class="empty">
        {{ t('yet_another_shopping_list', 'No groups yet — create one or import from Cookbook.') }}
      </p>
    </div>

    <RecipePicker
      v-if="pickerOpen"
      @imported="onImported"
      @close="pickerOpen = false"
      @error="$emit('error', $event)"
    />
  </div>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'
import Sortable from 'sortablejs'
import GroupEditor from './GroupEditor.vue'
import RecipePicker from './RecipePicker.vue'
import { createGroup, deleteGroup, reorderGroups, updateGroup } from '../api'

export default {
  name: 'GroupLibrary',
  components: { GroupEditor, RecipePicker },
  props: {
    groups: { type: Array, default: () => [] },
    lists: { type: Array, default: () => [] },
  },
  emits: ['refresh', 'error', 'add-to-list'],
  data() {
    return {
      editing: null,
      pickerOpen: false,
      sortable: null,
    }
  },
  mounted() {
    this.sortable = Sortable.create(this.$refs.groupList, {
      animation: 150,
      onEnd: async () => {
        const ids = [...this.$refs.groupList.children].map((el) => el.dataset.id)
        try {
          await reorderGroups(ids)
          this.$emit('refresh')
        } catch (e) {
          this.$emit('error', this.errText(e))
        }
      },
    })
  },
  methods: {
    t,
    errText(e) {
      return e?.response?.data?.error || String(e)
    },
    startCreate() {
      this.editing = { id: null, name: '', items: [] }
    },
    edit(group) {
      this.editing = JSON.parse(JSON.stringify(group))
    },
    onDragStart(event, group) {
      event.dataTransfer.setData('text/x-group-id', group.id)
      event.dataTransfer.effectAllowed = 'copy'
    },
    async onSave({ name, items }) {
      try {
        if (this.editing.id) {
          await updateGroup(this.editing.id, name, items)
        } else {
          await createGroup(name, items)
        }
        this.editing = null
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async remove(group) {
      if (!confirm(this.t('yet_another_shopping_list', 'Delete group "{name}"?', { name: group.name }))) {
        return
      }
      try {
        await deleteGroup(group.id)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    openRecipePicker() {
      this.pickerOpen = true
    },
    onImported() {
      this.pickerOpen = false
      this.$emit('refresh')
    },
  },
}
</script>

<style scoped>
/* Middle column: full-height flex so the toolbar stays put while groups scroll. */
.group-library {
  height: 100%;
  min-height: 0;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  padding: 12px;
}
.toolbar {
  flex-shrink: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 12px;
}
.toolbar .btn { width: 100%; white-space: nowrap; }
.btn {
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border, rgba(0, 0, 0, 0.1));
  background: transparent;
  color: var(--color-main-text);
  cursor: pointer;
}
.btn:hover { background: var(--color-background-hover, rgba(0, 0, 0, 0.05)); }
.btn.primary {
  background: var(--color-primary-element);
  border-color: transparent;
  color: var(--color-primary-element-text);
  font-weight: 600;
}
.btn.primary:hover { background: var(--color-primary-element-hover); }
.btn.danger { color: var(--color-error-text, #e02424); }
.btn.tiny { padding: 2px 8px; }
.library-scroll {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}
.groups { list-style: none; padding: 0; margin: 0; display: grid; gap: 2px; }
/* Notes-style: plain rows, no cards — background only on hover. */
.group {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  padding: 10px 12px;
  border: none;
  border-radius: var(--border-radius-large, 8px);
  background: transparent;
  cursor: grab;
}
.group:hover { background: var(--color-background-hover, rgba(0, 0, 0, 0.05)); }
.grip { color: var(--color-text-lighter); cursor: grab; }
.group-info { flex: 1 1 120px; min-width: 0; }
.count { color: var(--color-text-lighter); font-size: 0.85em; margin-left: 8px; }
.preview { margin: 6px 0 0; padding-left: 18px; color: var(--color-text-lighter); font-size: 0.9em; }
/* Actions wrap under the info in the narrow column. */
.group-actions { display: flex; flex-wrap: wrap; gap: 4px; width: 100%; }
.editor-wrap { margin-bottom: 12px; }
.empty { color: var(--color-text-lighter); }
</style>