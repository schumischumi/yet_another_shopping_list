<template>
  <div class="picker-overlay" @click.self="$emit('close')">
    <div class="picker">
      <h3>{{ t('yet_another_shopping_list', 'Import from Cookbook') }}</h3>
      <p v-if="loading">{{ t('yet_another_shopping_list', 'Loading recipes…') }}</p>
      <p v-else-if="error" class="error">{{ error }}</p>
      <ul v-else>
        <li v-for="recipe in recipes" :key="recipe.path">
          <button class="btn" @click="importRecipe(recipe)">
            {{ recipe.name }}
            <span class="count">({{ t('yet_another_shopping_list', '{n} ingredients', { n: recipe.ingredientCount }) }})</span>
          </button>
        </li>
        <li v-if="!recipes.length" class="empty">
          {{ t('yet_another_shopping_list', 'No recipes found in the Cookbook folder.') }}
        </li>
      </ul>
      <button class="btn" @click="$emit('close')">{{ t('yet_another_shopping_list', 'Close') }}</button>
    </div>
  </div>
</template>

<script>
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
    }
  },
  mounted() {
    this.load()
  },
  methods: {
    t,
    async load() {
      try {
        this.recipes = await getCookbookRecipes()
        this.error = ''
      } catch (e) {
        this.error = e?.response?.data?.error || String(e)
      } finally {
        this.loading = false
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
.picker {
  background: var(--color-main-background);
  color: var(--color-main-text);
  border-radius: var(--border-radius-large, 8px);
  padding: 16px;
  width: min(480px, 90vw);
  max-height: 80vh;
  overflow-y: auto;
}
.picker h3 { margin-top: 0; }
.picker ul { list-style: none; padding: 0; margin: 0 0 12px; }
.picker li { margin-bottom: 6px; }
.picker .btn {
  width: 100%;
  text-align: left;
  padding: 8px 14px;
  border-radius: var(--border-radius-large, 8px);
  border: 1px solid var(--color-border-dark, #ccc);
  background: var(--color-background-hover, #f5f5f5);
  color: var(--color-main-text);
  cursor: pointer;
}
.count { color: var(--color-text-lighter); font-size: 0.85em; }
.error { color: var(--color-error-text, #e02424); }
.empty { color: var(--color-text-lighter); }
</style>