<template>
  <div class="app">
    <p v-if="error" class="error">{{ error }}</p>

    <div class="columns" :style="{ '--groups-width': groupsWidth + 'px' }">
      <div class="col col-lists">
        <ListSidebar
          :lists="lists"
          :selected-id="selectedListId"
          @update:selected-id="selectedListId = $event"
          @refresh="refresh"
          @error="error = $event"
          @open-settings="settingsOpen = true"
        />
      </div>

      <div class="col col-groups">
        <GroupLibrary
          :groups="groups"
          :lists="lists"
          @refresh="refresh"
          @error="error = $event"
          @add-to-list="onAddToSelectedList"
        />
      </div>

      <div
        class="splitter"
        title="Resize"
        @mousedown.prevent="startSplitterDrag"
      ></div>

      <div class="col col-detail">
        <ListPane
          :lists="lists"
          :groups="groups"
          :selected-id="selectedListId"
          :settings="settings"
          @refresh="refresh"
          @error="error = $event"
        />
      </div>
    </div>

    <div v-if="settingsOpen" class="modal-overlay" @click.self="settingsOpen = false">
      <div class="modal" role="dialog" aria-modal="true">
        <button
          class="modal-close"
          :title="t('yet_another_shopping_list', 'Close')"
          @click="settingsOpen = false"
        >✕</button>
        <SettingsPane
          @refresh="refresh"
          @error="error = $event"
        />
      </div>
    </div>
  </div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import ListSidebar from './components/ListSidebar.vue'
import ListPane from './components/ListPane.vue'
import GroupLibrary from './components/GroupLibrary.vue'
import SettingsPane from './components/SettingsPane.vue'
import { addGroupToList, getGroups, getLists, getSettings } from './api'

export default {
  name: 'App',
  components: { ListSidebar, ListPane, GroupLibrary, SettingsPane },
  data() {
    return {
      groups: [],
      lists: [],
      settings: {},
      selectedListId: null,
      error: '',
      settingsOpen: false,
      groupsWidth: 250,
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
    startSplitterDrag(event) {
      const startX = event.clientX
      const startWidth = this.groupsWidth
      const onMove = (e) => {
        this.groupsWidth = Math.min(480, Math.max(180, startWidth + e.clientX - startX))
      }
      const onUp = () => {
        document.removeEventListener('mousemove', onMove)
        document.removeEventListener('mouseup', onUp)
        document.body.style.cursor = ''
      }
      document.body.style.cursor = 'col-resize'
      document.addEventListener('mousemove', onMove)
      document.addEventListener('mouseup', onUp)
    },
  },
}
</script>

<style>
/* #content is a flex-row; the mount div is a flex item that would otherwise
   shrink-to-fit its content and leave a gap on the right. Let it fill. */
#yet-another-shopping-list {
  flex: 1 1 auto;
  min-width: 0;
}
</style>

<style scoped>
.app {
  color: var(--color-main-text);
  /* Nextcloud's #content is a fixed-height flex box with overflow:clip, so a
     tall app gets clipped with no scrollbar. Fill the available height and
     let each column scroll on its own (Notes-app style). */
  height: 100%;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
}
.error {
  flex-shrink: 0;
  margin: 8px 12px 0;
  color: var(--color-error-text, #e02424);
  background: var(--color-error-bg, #fde8e8);
  padding: 8px 12px;
  border-radius: var(--border-radius-large, 8px);
}

/* Three full-height columns with independent scroll, like the Notes app. */
.columns {
  flex: 1 1 auto;
  min-height: 0;
  display: flex;
}
.col {
  min-width: 0;
}
.col-lists {
  flex: 0 0 300px;
  overflow: hidden;
}
/* Middle column shares the right column's background (Notes pattern). */
.col-groups {
  flex: 0 0 var(--groups-width, 250px);
  overflow: hidden;
  background: var(--color-main-background);
}
.col-detail {
  flex: 1 1 auto;
  overflow-y: auto;
  background: var(--color-main-background);
}

/* Thin splitter between middle and right; drag to resize. */
.splitter {
  flex: 0 0 7px;
  align-self: stretch;
  cursor: col-resize;
  position: relative;
}
.splitter::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 3px;
  width: 1px;
  background: var(--color-border, rgba(0, 0, 0, 0.1));
}
/* Small centered handle, like the Notes splitter. */
.splitter::before {
  content: '';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 3px;
  height: 28px;
  border-radius: 2px;
  background: var(--color-border-dark, #ccc);
}
.splitter:hover::after,
.splitter:active::after {
  background: var(--color-primary-element);
  width: 2px;
  left: 2.5px;
}
.splitter:hover::before {
  background: var(--color-primary-element);
}

/* Settings modal — keeps the three columns intact behind the backdrop. */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
}
.modal {
  position: relative;
  background: var(--color-main-background);
  color: var(--color-main-text);
  border-radius: var(--border-radius-large, 8px);
  padding: 16px 20px;
  width: min(560px, 90vw);
  max-height: 85vh;
  overflow-y: auto;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.25);
}
.modal-close {
  position: absolute;
  top: 10px;
  right: 10px;
  border: none;
  background: transparent;
  color: var(--color-text-lighter);
  cursor: pointer;
  font-size: 1em;
  padding: 4px 8px;
}
.modal-close:hover {
  color: var(--color-main-text);
}

@media (max-width: 720px) {
  .columns {
    flex-direction: column;
    overflow-y: auto;
  }
  .col-lists,
  .col-groups {
    flex: 0 0 auto;
    max-height: 45vh;
  }
  .col-detail {
    flex: 1 1 auto;
    overflow-y: visible;
  }
  .splitter {
    display: none;
  }
}
</style>