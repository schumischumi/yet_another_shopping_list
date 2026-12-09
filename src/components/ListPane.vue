<template>
  <div
    class="list-pane"
    @dragover.prevent
    @drop.prevent="onDropGroup"
  >
    <div class="list-toolbar">
      <select :value="selectedId || ''" @change="$emit('update:selected-id', $event.target.value || null)">
        <option v-for="list in lists" :key="list.id" :value="list.id">{{ list.name }}</option>
        <option v-if="!lists.length" value="">{{ t('yet_another_shopping_list', 'No lists yet') }}</option>
      </select>
      <input
        v-model="newListName"
        :placeholder="t('yet_another_shopping_list', 'New list name')"
        @keyup.enter="createNewList"
      />
      <button class="btn" @click="createNewList">{{ t('yet_another_shopping_list', 'Add list') }}</button>
      <button
        v-if="list"
        class="btn danger"
        @click="removeList"
      >{{ t('yet_another_shopping_list', 'Delete list') }}</button>
    </div>

    <div v-if="!list" class="empty">
      {{ t('yet_another_shopping_list', 'Create a list, then drag groups onto it.') }}
    </div>

    <template v-else>
      <BuiltFrom
        :list="list"
        @re-add="onReAdd"
        @error="$emit('error', $event)"
      />

      <div class="list-actions">
        <button class="btn" @click="doExport">{{ t('yet_another_shopping_list', 'Export to Notes') }}</button>
        <button class="btn" @click="doSync">{{ t('yet_another_shopping_list', 'Sync checkboxes') }}</button>
        <button class="btn" @click="doClearChecked">{{ t('yet_another_shopping_list', 'Clear checked') }}</button>
        <span v-if="message" class="message">{{ message }}</span>
      </div>

      <ul ref="itemList" class="items" @dragover.prevent>
        <li
          v-for="item in list.items"
          :key="item.id"
          :data-id="item.id"
          class="item"
          :class="{ checked: item.checked, 'from-group': item.fromGroup }"
        >
          <input type="checkbox" :checked="item.checked" @change="toggleItem(item)" />
          <input class="qty" v-model="item.qty" @change="saveItems" />
          <input class="name" v-model="item.name" @change="saveItems" />
          <span v-if="item.fromGroup" class="badge" :title="t('yet_another_shopping_list', 'From group')">📋</span>
          <button class="btn tiny" @click="removeItem(item)">✕</button>
        </li>
      </ul>

      <div class="add-item">
        <input v-model="newQty" :placeholder="t('yet_another_shopping_list', 'Qty')" />
        <input
          v-model="newName"
          :placeholder="t('yet_another_shopping_list', 'Add item')"
          @keyup.enter="addItem"
        />
        <button class="btn" @click="addItem">{{ t('yet_another_shopping_list', 'Add') }}</button>
      </div>

      <p class="hint">
        {{ t('yet_another_shopping_list', 'Drag groups onto this list (or use “Add to list” on a group).') }}
      </p>
    </template>
  </div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import Sortable from 'sortablejs'
import BuiltFrom from './BuiltFrom.vue'
import {
  addGroupToList, addListItem, clearChecked, createList, deleteList, deleteListItem,
  exportList, reAddFromHistory, reorderList, syncList, updateListItems,
} from '../api'

export default {
  name: 'ListPane',
  components: { BuiltFrom },
  props: {
    lists: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    selectedId: { type: String, default: null },
    settings: { type: Object, default: () => ({}) },
  },
  emits: ['update:selected-id', 'refresh', 'error'],
  data() {
    return {
      newListName: '',
      newName: '',
      newQty: '',
      message: '',
      sortable: null,
    }
  },
  computed: {
    list() {
      return this.lists.find((l) => l.id === this.selectedId) || null
    },
  },
  mounted() {
    this.initSortable()
  },
  watch: {
    selectedId() {
      this.$nextTick(this.initSortable)
    },
  },
  methods: {
    t,
    initSortable() {
      if (this.sortable) {
        this.sortable.destroy()
        this.sortable = null
      }
      if (!this.$refs.itemList) {
        return
      }
      this.sortable = Sortable.create(this.$refs.itemList, {
        animation: 150,
        onEnd: async () => {
          if (!this.list) {
            return
          }
          const ids = [...this.$refs.itemList.children].map((el) => el.dataset.id)
          try {
            // Save first, then refresh — refreshing before the PUT lands can
            // re-render the stale server order and snap the drag back.
            await reorderList(this.list.id, ids)
            this.$emit('refresh')
          } catch (e) {
            this.$emit('error', this.errText(e))
          }
        },
      })
    },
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
    async removeList() {
      if (!this.list || !confirm(this.t('yet_another_shopping_list', 'Delete this list?'))) {
        return
      }
      try {
        await deleteList(this.list.id)
        this.$emit('update:selected-id', null)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async toggleItem(item) {
      item.checked = !item.checked
      await this.saveItems()
    },
    async saveItems() {
      if (!this.list) {
        return
      }
      try {
        await updateListItems(this.list.id, this.list.items)
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async addItem() {
      const name = this.newName.trim()
      if (!name || !this.list) {
        return
      }
      try {
        await addListItem(this.list.id, { name, qty: this.newQty.trim() })
        this.newName = ''
        this.newQty = ''
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async removeItem(item) {
      try {
        await deleteListItem(this.list.id, item.id)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async doClearChecked() {
      if (!this.list) {
        return
      }
      try {
        await clearChecked(this.list.id)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async onDropGroup(event) {
      const groupId = event.dataTransfer.getData('text/x-group-id')
      if (!groupId || !this.list) {
        return
      }
      try {
        await addGroupToList(this.list.id, groupId)
        this.message = this.t('yet_another_shopping_list', 'Group added to list')
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async onReAdd(entryId) {
      if (!this.list) {
        return
      }
      try {
        await reAddFromHistory(this.list.id, entryId)
        this.message = this.t('yet_another_shopping_list', 'Group re-added')
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async doExport() {
      if (!this.list) {
        return
      }
      try {
        const result = await exportList(this.list.id, {
          groupHeadings: this.settings.exportGroupHeadings !== false,
          uncheckedOnly: !!this.settings.exportUncheckedOnly,
        })
        this.message = this.t('yet_another_shopping_list', 'Exported to {file}', { file: result.filename })
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
    async doSync() {
      if (!this.list) {
        return
      }
      try {
        const result = await syncList(this.list.id)
        this.message = result.synced
          ? this.t('yet_another_shopping_list', 'Checkboxes synced from {file}', { file: result.filename })
          : this.t('yet_another_shopping_list', 'Nothing to sync — export the list first')
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', this.errText(e))
      }
    },
  },
}
</script>

<style scoped>
.list-toolbar {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
.list-toolbar select, .list-toolbar input {
  padding: 8px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.list-actions {
  display: flex;
  gap: 8px;
  align-items: center;
  margin-bottom: 12px;
  flex-wrap: wrap;
}
.btn {
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-background-hover, #f5f5f5);
  color: var(--color-main-text);
  cursor: pointer;
}
.btn.danger { color: var(--color-error-text, #e02424); }
.btn.tiny { padding: 2px 8px; }
.items { list-style: none; padding: 0; margin: 0 0 12px; }
.item {
  display: flex;
  gap: 8px;
  align-items: center;
  padding: 6px 8px;
  border-radius: var(--border-radius-large, 8px);
  background: var(--color-background-hover, #fafafa);
  margin-bottom: 4px;
  cursor: grab;
}
.item.checked .name { text-decoration: line-through; opacity: 0.6; }
.item .qty { width: 90px; }
.item .name { flex: 1; }
.item input {
  border: none;
  background: transparent;
  color: var(--color-main-text);
  font-size: 1em;
}
.badge { font-size: 0.85em; }
.add-item { display: flex; gap: 8px; margin-bottom: 8px; }
.add-item input {
  padding: 8px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.add-item input:first-child { width: 90px; }
.empty, .hint { color: var(--color-text-lighter); }
.message { color: var(--color-text-lighter); font-size: 0.9em; }
</style>