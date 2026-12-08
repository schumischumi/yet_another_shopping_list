import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const api = axios.create({
  baseURL: generateUrl('/apps/yet_another_shopping_list/api'),
})

function unwrap(promise) {
  return promise.then((r) => r.data)
}

// Groups
export const getGroups = () => unwrap(api.get('/groups')).then((d) => d.groups)
export const createGroup = (name, items = []) => unwrap(api.post('/groups', { name, items }))
export const updateGroup = (id, name, items) => unwrap(api.put(`/groups/${encodeURIComponent(id)}`, { name, items }))
export const deleteGroup = (id) => unwrap(api.delete(`/groups/${encodeURIComponent(id)}`))
export const reorderGroups = (ids) => unwrap(api.post('/groups/reorder', { ids }))

// Lists
export const getLists = () => unwrap(api.get('/lists')).then((d) => d.lists)
export const createList = (name) => unwrap(api.post('/lists', { name }))
export const deleteList = (id) => unwrap(api.delete(`/lists/${encodeURIComponent(id)}`))
export const updateListItems = (id, items) => unwrap(api.put(`/lists/${encodeURIComponent(id)}/items`, { items }))
export const addListItem = (id, item) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/items`, item))
export const deleteListItem = (id, itemId) => unwrap(api.delete(`/lists/${encodeURIComponent(id)}/items/${encodeURIComponent(itemId)}`))
export const clearChecked = (id) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/clear-checked`))
export const reorderList = (id, ids) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/reorder`, { ids }))
export const addGroupToList = (id, groupId) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/add-group`, { groupId }))
export const reAddFromHistory = (id, entryId) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/re-add`, { entryId }))
export const exportList = (id, options = {}) =>
  unwrap(api.post(`/lists/${encodeURIComponent(id)}/export`, {
    groupHeadings: options.groupHeadings !== false,
    uncheckedOnly: !!options.uncheckedOnly,
  }))
export const syncList = (id) => unwrap(api.post(`/lists/${encodeURIComponent(id)}/sync`))

// Cookbook
export const getCookbookRecipes = () => unwrap(api.get('/cookbook/recipes')).then((d) => d.recipes)
export const importCookbookRecipe = (recipePath) => unwrap(api.post('/cookbook/import', { recipePath }))

// Settings
export const getSettings = () => unwrap(api.get('/settings'))
export const saveSettings = (settings) => unwrap(api.put('/settings', settings))