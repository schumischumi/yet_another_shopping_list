<template>
  <div class="app">
    <header class="app-header">
      <h2>{{ t('yet_another_shopping_list', 'Shopping List') }}</h2>
      <nav class="tabs">
        <button :class="{ active: tab === 'main' }" @click="tab = 'main'">
          {{ t('yet_another_shopping_list', 'Lists') }}
        </button>
        <button :class="{ active: tab === 'settings' }" @click="tab = 'settings'">
          {{ t('yet_another_shopping_list', 'Settings') }}
        </button>
      </nav>
    </header>

    <p v-if="error" class="error">{{ error }}</p>

    <div class="app-content">
      <div v-if="tab === 'main'" class="panes">
        <GroupLibrary
          class="pane pane-groups"
          :groups="groups"
          :lists="lists"
          @refresh="refresh"
          @error="error = $event"
          @add-to-list="onAddToSelectedList"
        />
        <ListPane
          class="pane pane-list"
          :lists="lists"
          :groups="groups"
          :selected-id="selectedListId"
          :settings="settings"
          @update:selected-id="selectedListId = $event"
          @refresh="refresh"
          @error="error = $event"
        />
      </div>
      <SettingsPane
        v-else
        @refresh="refresh"
        @error="error = $event"
      />
    </div>
  </div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import ListPane from './components/ListPane.vue'
import GroupLibrary from './components/GroupLibrary.vue'
import SettingsPane from './components/SettingsPane.vue'
import { addGroupToList, getGroups, getLists, getSettings } from './api'

export default {
  name: 'App',
  components: { ListPane, GroupLibrary, SettingsPane },
  data() {
    return {
      tab: 'main',
      groups: [],
      lists: [],
      settings: {},
      selectedListId: null,
      error: '',
    }
  },
  mounted() {
    this.refresh()
  },
  methods: {
    t,
    async onAddToSelectedList(group) {
      // Touch fallback for drag & drop: add the group to the currently selected list.
      if (!this.selectedListId) {
        this.error = this.t('yet_another_shopping_list', 'Select a list first')
        return
      }
      try {
        await addGroupToList(this.selectedListId, group.id)
        this.error = ''
        this.refresh()
      } catch (e) {
        this.error = e?.response?.data?.error || String(e)
      }
    },
    async refresh() {
      try {
        const [groups, lists, settings] = await Promise.all([
          getGroups(),
          getLists(),
          getSettings(),
        ])
        this.groups = groups
        this.lists = lists
        this.settings = settings
        if (!this.selectedListId && lists.length > 0) {
          this.selectedListId = lists[0].id
        }
        this.error = ''
      } catch (e) {
        this.error = e?.response?.data?.error || String(e)
      }
    },
  },
}
</script>

<style scoped>
.app {
  max-width: 1100px;
  margin: 0 auto;
  padding: 16px;
  color: var(--color-main-text);
  /* Nextcloud's #content is a fixed-height flex box with overflow:clip, so a
     tall app gets clipped with no scrollbar. Fill the available height and let
     the content region scroll instead (header stays put). */
  height: 100%;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
}
.app-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
  flex-shrink: 0;
}
/* Scrollable region below the fixed header (list panes or settings). */
.app-content {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}
.tabs button {
  padding: 8px 16px;
  border: none;
  background: transparent;
  color: var(--color-text-lighter);
  cursor: pointer;
  border-bottom: 2px solid transparent;
  font-size: 1em;
}
.tabs button.active {
  color: var(--color-main-text);
  border-bottom-color: var(--color-primary-element);
}
.error {
  color: var(--color-error-text, #e02424);
  background: var(--color-error-bg, #fde8e8);
  padding: 8px 12px;
  border-radius: var(--border-radius-large, 8px);
}
/* Two-pane layout (PLAN §8): group library left, shopping list right.
   Drag & drop needs both visible at once; stacks on narrow screens. */
.panes {
  display: flex;
  gap: 20px;
  align-items: flex-start;
}
.pane-groups {
  flex: 0 1 340px;
  min-width: 280px;
}
.pane-list {
  flex: 1 1 auto;
  min-width: 0;
}
@media (max-width: 720px) {
  .panes { flex-direction: column; }
  .pane-groups, .pane-list { width: 100%; }
}
</style>