<template>
  <div class="app">
    <header class="app-header">
      <h2>{{ t('yet_another_shopping_list', 'Shopping List') }}</h2>
      <nav class="tabs">
        <button :class="{ active: tab === 'lists' }" @click="tab = 'lists'">
          {{ t('yet_another_shopping_list', 'Lists') }}
        </button>
        <button :class="{ active: tab === 'groups' }" @click="tab = 'groups'">
          {{ t('yet_another_shopping_list', 'Groups') }}
        </button>
        <button :class="{ active: tab === 'settings' }" @click="tab = 'settings'">
          {{ t('yet_another_shopping_list', 'Settings') }}
        </button>
      </nav>
    </header>

    <p v-if="error" class="error">{{ error }}</p>

    <ListPane
      v-if="tab === 'lists'"
      :lists="lists"
      :groups="groups"
      :selected-id="selectedListId"
      :settings="settings"
      @update:selected-id="selectedListId = $event"
      @refresh="refresh"
      @error="error = $event"
    />
    <GroupLibrary
      v-if="tab === 'groups'"
      :groups="groups"
      :lists="lists"
      @refresh="refresh"
      @error="error = $event"
      @add-to-list="onAddToSelectedList"
    />
    <SettingsPane
      v-if="tab === 'settings'"
      @refresh="refresh"
      @error="error = $event"
    />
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
      tab: 'lists',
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
        this.error = this.t('yet_another_shopping_list', 'Select a list first (Lists tab)')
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
}
.app-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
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
</style>