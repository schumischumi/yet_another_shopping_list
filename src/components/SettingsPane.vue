<template>
  <form class="settings" @submit.prevent="save">
    <h3>{{ t('yet_another_shopping_list', 'Settings') }}</h3>

    <label>
      {{ t('yet_another_shopping_list', 'Data folder (empty = localized default, e.g. /Einkaufsliste)') }}
      <input v-model="form.dataFolder" :placeholder="resolved.dataFolder || t('yet_another_shopping_list', 'auto')" />
    </label>

    <label>
      {{ t('yet_another_shopping_list', 'Cookbook recipe folder (override; empty = auto-detect)') }}
      <input v-model="form.cookbookFolder" :placeholder="resolved.cookbookFolder || t('yet_another_shopping_list', 'auto-detect')" />
    </label>

    <label>
      {{ t('yet_another_shopping_list', 'Notes export folder (override; empty = auto-detect)') }}
      <input v-model="form.notesFolder" :placeholder="resolved.notesFolder || t('yet_another_shopping_list', 'auto-detect')" />
    </label>

    <label>
      {{ t('yet_another_shopping_list', 'Notes category (subfolder inside the Notes folder)') }}
      <input v-model="form.notesCategory" :placeholder="resolved.notesExportFolder || t('yet_another_shopping_list', 'auto-detect')" />
    </label>

    <label class="checkbox">
      <input type="checkbox" v-model="form.exportGroupHeadings" />
      {{ t('yet_another_shopping_list', 'Use group headings (## sections) in the export') }}
    </label>

    <label class="checkbox">
      <input type="checkbox" v-model="form.exportUncheckedOnly" />
      {{ t('yet_another_shopping_list', 'Export unchecked items only') }}
    </label>

    <button type="submit" class="btn primary">{{ t('yet_another_shopping_list', 'Save settings') }}</button>
    <span v-if="saved" class="saved">{{ t('yet_another_shopping_list', 'Saved') }}</span>

    <section class="resolved">
      <h4>{{ t('yet_another_shopping_list', 'Resolved folders') }}</h4>
      <dl>
        <dt>{{ t('yet_another_shopping_list', 'Data folder') }}</dt>
        <dd>{{ resolved.dataFolder || '—' }}</dd>
        <dt>{{ t('yet_another_shopping_list', 'Cookbook recipes') }}</dt>
        <dd>
          {{ resolved.cookbookFolder || '—' }}
          <span v-if="resolved.cookbookInstalled === false" class="warn">
            {{ t('yet_another_shopping_list', '(Cookbook app not enabled)') }}
          </span>
        </dd>
        <dt>{{ t('yet_another_shopping_list', 'Notes export') }}</dt>
        <dd>{{ resolved.notesExportFolder || '—' }}</dd>
      </dl>
    </section>
  </form>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'
import { getSettings, saveSettings } from '../api'

export default {
  name: 'SettingsPane',
  emits: ['refresh', 'error'],
  data() {
    return {
      form: {
        dataFolder: '',
        cookbookFolder: '',
        notesFolder: '',
        notesCategory: '',
        exportGroupHeadings: true,
        exportUncheckedOnly: false,
      },
      resolved: {},
      saved: false,
    }
  },
  mounted() {
    this.load()
  },
  methods: {
    t,
    async load() {
      try {
        const settings = await getSettings()
        this.form.dataFolder = settings.dataFolder || ''
        this.form.cookbookFolder = settings.cookbookFolder || ''
        this.form.notesFolder = settings.notesFolder || ''
        this.form.notesCategory = settings.notesCategory || ''
        this.form.exportGroupHeadings = !!settings.exportGroupHeadings
        this.form.exportUncheckedOnly = !!settings.exportUncheckedOnly
        this.resolved = settings.resolved || {}
      } catch (e) {
        this.$emit('error', e?.response?.data?.error || String(e))
      }
    },
    async save() {
      try {
        await saveSettings(this.form)
        this.saved = true
        setTimeout(() => { this.saved = false }, 2000)
        this.$emit('refresh')
      } catch (e) {
        this.$emit('error', e?.response?.data?.error || String(e))
      }
    },
  },
}
</script>

<style scoped>
.settings { max-width: 560px; }
.settings h3 { margin-top: 0; }
.settings label { display: block; margin-bottom: 12px; }
.settings label.checkbox { display: flex; gap: 8px; align-items: center; }
.settings input[type="text"], .settings input:not([type]) {
  display: block;
  width: 100%;
  margin-top: 4px;
  padding: 8px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.btn {
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-background-hover, #f5f5f5);
  color: var(--color-main-text);
  cursor: pointer;
}
.btn.primary { background: var(--color-primary-element); color: var(--color-primary-element-text, #fff); border-color: transparent; }
.saved { margin-left: 8px; color: var(--color-success-text, #2e7d32); }
.resolved { margin-top: 20px; }
.resolved dl { display: grid; grid-template-columns: auto 1fr; gap: 4px 12px; }
.resolved dt { color: var(--color-text-lighter); }
.resolved dd { margin: 0; }
.warn { color: var(--color-warning-text, #f59e0b); font-size: 0.85em; }
</style>