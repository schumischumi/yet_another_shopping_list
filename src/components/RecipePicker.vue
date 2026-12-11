<template>
  <div class="picker-overlay" @click.self="$emit('close')">
    <div class="picker" role="dialog" aria-modal="true">
      <h3>{{ t('yet_another_shopping_list', 'Import from Cookbook') }}</h3>

      <input
        v-if="ready && recipes.length"
        ref="searchInput"
        v-model="query"
        class="search"
        type="search"
        :placeholder="t('yet_another_shopping_list', 'Search recipes…')"
      />

      <p v-if="loading">{{ t('yet_another_shopping_list', 'Loading recipes…') }}</p>
      <p v-else-if="error" class="error">{{ error }}</p>

      <div v-else class="picker-list">
        <ul>
          <li v-for="recipe in filteredRecipes" :key="recipe.path">
            <button class="btn" @click="importRecipe(recipe)">
              {{ recipe.name }}
              <span class="count">({{ t('yet_another_shopping_list', '{n} ingredients', { n: recipe.ingredientCount }) }})</span>
            </button>
          </li>
          <li v-if="!filteredRecipes.length" class="empty">
            {{ query
              ? t('yet_another_shopping_list', 'No recipes match your search.')
              : t('yet_another_shopping_list', 'No recipes found in the Cookbook folder.')
            }}
          </li>
        </ul>
      </div>

      <button class="btn close" @click="$emit('close')">{{ t('yet_another_shopping_list', 'Close') }}</button>
    </div>
  </div>
</template>

<script>
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later
import { t } from '@nextcloud/l10n'
import { getCookbookRecipes, importCookbookRecipe } from '../api'

export default {
  name: 'RecipePicker',
  emits: ['imported', 'close', 'error'],
  data() {
    return {
      recipes: [],
      loading: true,
      error: '',
      query: '',
    }
  },
  computed: {
    ready() {
      return !this.loading && !this.error
    },
    filteredRecipes() {
      const q = this.normalize(this.query)
      if (!q) {
        return this.recipes
      }
      return this.recipes.filter((r) => this.normalize(r.name).includes(q))
    },
  },
  mounted() {
    this.load()
  },
  methods: {
    t,
    /**
     * Case-insensitive matching with German umlaut folding, so e.g.
     * "gruesse" also finds "Grüße" and "filettopf" finds "Filettopf …".
     */
    normalize(s) {
      return String(s)
        .toLowerCase()
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss')
    },
    async load() {
      try {
        this.recipes = await getCookbookRecipes()
        this.error = ''
      } catch (e) {
        this.error = e?.response?.data?.error || String(e)
      } finally {
        this.loading = false
        // Focus the search field once the list is rendered so the user can type right away.
        this.$nextTick(() => this.$refs.searchInput?.focus())
      }
    },
    async importRecipe(recipe) {
      try {
        await importCookbookRecipe(recipe.path)
        this.$emit('imported')
      } catch (e) {
        this.$emit('error', e?.response?.data?.error || String(e))
      }
    },
  },
}
</script>

<style scoped>
.picker-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
}
/* The dialog itself never scrolls: it is a flex column whose only scrollable
   region is the recipe list below. With few/short entries the list fits and no
   scrollbar appears; with very long lists only the list scrolls (header, search
   and close button stay pinned). */
.picker {
  background: var(--color-main-background);
  color: var(--color-main-text);
  border-radius: var(--border-radius-large, 8px);
  padding: 16px;
  width: min(480px, 90vw);
  max-height: 80vh;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
}
.picker h3 {
  margin: 0 0 12px;
  flex-shrink: 0;
}
.picker .search {
  flex-shrink: 0;
  width: 100%;
  margin: 0 0 12px;
  padding: 8px 10px;
  font-size: 1em;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-main-background);
  color: var(--color-main-text);
}
.picker-list {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  /* Keep wheel events inside the list — they must not chain to the page behind. */
  overscroll-behavior: contain;
  margin-bottom: 12px;
}
.picker-list ul { list-style: none; padding: 0; margin: 0; }
.picker-list li { margin-bottom: 6px; }
.picker-list li:last-child { margin-bottom: 0; }
.picker .btn {
  width: 100%;
  margin: 0;
  text-align: left;
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-background-hover, #f5f5f5);
  color: var(--color-main-text);
  cursor: pointer;
}
.picker .btn.close { flex-shrink: 0; }
.count { color: var(--color-text-lighter); font-size: 0.85em; }
.error { color: var(--color-error-text, #e02424); }
.empty { color: var(--color-text-lighter); }
</style>