<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { allResources, api } from './api'
import AppearanceMenu from './AppearanceMenu.vue'
import { useAppearance } from './appearance'
import BbcodeEditor from './BbcodeEditor.vue'
import PanelIcon from './PanelIcon.vue'
import { editableBbcode, messageForSmf } from './bbcode'
import { languages, russian } from './i18n'
import { groupTypes, resources } from './resources'

const views = [['overview', 'Overview'], ...Object.entries(resources).map(([key, spec]) => [key, spec.label])]
const listRefs = { boards: ['categories', 'boards'], topics: ['boards'], members: ['groups'] }
const pageSize = 10
const languageKey = 'smf-fastapi-language'
const language = ref('en')
const { mode, accent, scheme, accentColor } = useAppearance()
try {
  const savedLanguage = localStorage.getItem(languageKey)
  if (Object.hasOwn(languages, savedLanguage)) language.value = savedLanguage
} catch {
  // The selector still works when browser storage is disabled.
}
const formatNumber = computed(() => new Intl.NumberFormat(language.value))
const authenticated = ref(null)
const forumUrl = ref('')
const password = ref('')
const sessionError = ref('')
const working = ref(false)
const view = ref('overview')
const rows = ref([])
const counts = ref({})
const lookups = ref({})
const total = ref(0)
const offset = ref(0)
const search = ref('')
const loading = ref(false)
const error = ref('')
const notice = ref('')
const dialog = ref(null)
const editor = ref(null)
const bbcodeEditors = new Map()
const editorError = ref('')
const editorLoading = ref(false)
const dragged = ref(null)
const dropTarget = ref(null)
let loadVersion = 0
let editorVersion = 0

const spec = computed(() => resources[view.value])
const heading = computed(() => spec.value?.label || 'Forum administration')
const filtered = computed(() => {
  const query = search.value.trim().toLocaleLowerCase(language.value)
  if (!query) return rows.value
  const keys = [spec.value.title, 'id', ...spec.value.columns.map(([key]) => key)]
  return rows.value.filter(row => keys.some(key => cell(row, key).toLocaleLowerCase(language.value).includes(query)))
})

function t(message) {
  return language.value === 'ru' && Object.hasOwn(russian, message) ? russian[message] : message
}

watch(language, value => {
  document.documentElement.lang = value
  document.title = t('SMF · Administration')
  try {
    localStorage.setItem(languageKey, value)
  } catch {
    // Keep the current selection even if it cannot be saved.
  }
}, { immediate: true })

function syncView() {
  const key = location.hash.slice(1)
  view.value = Object.hasOwn(resources, key) ? key : 'overview'
}

function report(err, target) {
  if (err.sessionExpired) {
    authenticated.value = false
    sessionError.value = 'Your session expired. Sign in again.'
  } else {
    target.value = err.message
  }
}

async function checkSession() {
  sessionError.value = ''
  try {
    const session = await api('session')
    forumUrl.value = session.forum_url
    authenticated.value = session.authenticated
    if (session.authenticated) load()
  } catch (err) {
    authenticated.value = false
    sessionError.value = err.message
  }
}

async function signIn() {
  working.value = true
  sessionError.value = ''
  try {
    await api('session', { method: 'POST', body: { password: password.value } })
    password.value = ''
    await checkSession()
  } catch (err) {
    sessionError.value = err.message
  } finally {
    working.value = false
  }
}

async function signOut() {
  try {
    await api('session', { method: 'DELETE' })
    authenticated.value = false
    sessionError.value = ''
  } catch (err) {
    report(err, error)
  }
}

async function references(names) {
  return Object.fromEntries(await Promise.all((names || []).map(async key => [key, await allResources(key)])))
}

async function load() {
  const version = ++loadVersion
  const key = view.value
  loading.value = true
  error.value = ''
  try {
    if (key === 'overview') {
      const entries = await Promise.all(Object.keys(resources).map(async name => [
        name, await api(`resources/${name}?limit=${name === 'topics' ? 5 : 1}`),
      ]))
      if (version !== loadVersion) return
      counts.value = Object.fromEntries(entries.map(([name, result]) => [name, result.meta.total]))
      rows.value = entries.find(([name]) => name === 'topics')[1].data
    } else {
      const [result, refs] = await Promise.all([
        api(`resources/${key}?limit=${pageSize}&offset=${offset.value}`),
        references(listRefs[key]),
      ])
      if (version !== loadVersion) return
      if (!result.data.length && offset.value > 0) {
        offset.value = Math.max(0, Math.ceil(result.meta.total / pageSize) * pageSize - pageSize)
        return load()
      }
      rows.value = result.data
      total.value = result.meta.total
      lookups.value = refs
    }
  } catch (err) {
    if (version === loadVersion) report(err, error)
  } finally {
    if (version === loadVersion) loading.value = false
  }
}

function goPage(next) {
  offset.value = next
  search.value = ''
  load()
}

watch(view, () => {
  rows.value = []
  offset.value = 0
  search.value = ''
  notice.value = ''
  if (authenticated.value) load()
})

onMounted(() => {
  syncView()
  window.addEventListener('hashchange', syncView)
  checkSession()
})
onUnmounted(() => window.removeEventListener('hashchange', syncView))

function labelFor(collection, id) {
  return lookups.value[collection]?.find(item => item.id === id)?.name || `#${id}`
}

function topicState(row) {
  return [
    !row.approved && t('Pending approval'),
    row.is_sticky && t('Pinned'),
    row.locked && t('Locked'),
  ].filter(Boolean).join(' · ') || t('Open')
}

function cell(row, key) {
  const value = row[key]
  if (key === 'category') return labelFor('categories', value)
  if (key === 'board' || key === 'parent') return value ? labelFor('boards', value) : '—'
  if (key === 'primary_group') return value === 0 ? t('Regular members') : labelFor('groups', value)
  if (key === 'starter') return value?.name || '—'
  if (key === 'type') return t(groupTypes[value] || '—')
  if (key === 'hidden') return t(value ? 'Hidden' : 'Visible')
  if (key === 'state') return topicState(row)
  if (key === 'min_posts' && value === -1) return '—'
  if (typeof value === 'boolean') return t(value ? 'Yes' : 'No')
  if (typeof value === 'number') return formatNumber.value.format(value)
  return value || '—'
}

async function openEditor(key, row = null) {
  const version = ++editorVersion
  const resource = resources[key]
  editor.value = { key, id: row?.id, title: row?.[resource.title], values: {}, initial: {}, refs: {} }
  editorError.value = ''
  editorLoading.value = true
  dialog.value.showModal()
  try {
    const [item, refs] = await Promise.all([
      row ? api(`resources/${key}/${row.id}`).then(result => result.data) : {},
      references(resource.refs),
    ])
    if (version !== editorVersion) return
    const values = Object.fromEntries(resource.fields.map(field => {
      let value = item[field.source || field.key] ?? field.default ?? ''
      if (field.type === 'checkbox') value = Boolean(value)
      if (field.type === 'bbcode') value = editableBbcode(value)
      return [field.key, value]
    }))
    Object.assign(editor.value, { values, initial: { ...values }, refs, deletable: item.deletable !== false })
  } catch (err) {
    if (version === editorVersion) report(err, editorError)
  } finally {
    if (version === editorVersion) editorLoading.value = false
  }
}

function closeEditor() {
  ++editorVersion
  editor.value = null
}

function parentChoices(boards, category, excluded) {
  const descendants = new Set([excluded])
  let size = 0
  while (size !== descendants.size) {
    size = descendants.size
    for (const board of boards) {
      if (descendants.has(board.parent)) descendants.add(board.id)
    }
  }
  return boards.filter(board => board.category === category && !descendants.has(board.id))
}

function options(field) {
  const { refs, id, values } = editor.value
  const ordinary = { id: 0, name: t('Regular members') }
  const groups = refs.groups || []
  // The API flags the groups that cannot be assigned by hand (the moderator group) as not assignable.
  const assignable = groups.filter(group => group.assignable !== false && group.min_posts === -1)
  switch (field.options) {
    case 'parents': return [{ id: 0, name: t('Top level') }, ...parentChoices(refs.boards, values.category, id)]
    case 'primaryGroups': return [ordinary, ...assignable]
    case 'memberGroups': return assignable
    case 'accessGroups': return [{ id: -1, name: t('Guests') }, ordinary, ...groups]
    case 'groupTypes': return groupTypes.map((name, id) => ({ id, name: t(name) }))
    default: return refs[field.options]
  }
}

function registerBbcode(key, component) {
  if (component) bbcodeEditors.set(key, component)
  else bbcodeEditors.delete(key)
}

function readBbcode() {
  for (const [key, component] of bbcodeEditors) {
    editor.value.values[key] = component.getValue()
  }
}

function confirmDelete() {
  readBbcode()
  editor.value.deleting = true
  editorError.value = ''
}

async function save() {
  if (!editor.value.deleting) readBbcode()
  const { key, id, values, initial, deleting } = editor.value
  const fields = resources[key].fields
  if (!deleting && fields.some(field => field.type === 'bbcode' && field.required && !values[field.key].trim())) {
    editorError.value = 'Enter the message text.'
    return
  }
  const path = `resources/${key}` + (id ? `/${id}` : '')
  const body = Object.fromEntries(fields.flatMap(field => {
    const { key, type } = field
    const value = values[key]
    if ((type === 'password' && !value) || (id && JSON.stringify(value) === JSON.stringify(initial[key]))) {
      return []
    }
    return [[key, type === 'bbcode' ? messageForSmf(value) : value]]
  }))
  if (id && !deleting && !Object.keys(body).length) {
    dialog.value.close()
    return
  }
  working.value = true
  editorError.value = ''
  try {
    await api(path, deleting ? { method: 'DELETE' } : { method: id ? 'PATCH' : 'POST', body })
    dialog.value.close()
    notice.value = deleting ? 'Record deleted.' : id ? 'Changes saved.' : 'Record created.'
    await load()
  } catch (err) {
    report(err, editorError)
  } finally {
    working.value = false
  }
}

function siblings(key, a, b) {
  return key === 'categories' || (a.parent === b.parent && a.category === b.category)
}

function dragStart(event, row) {
  dragged.value = row
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', String(row.id))
}

function dragOver(event, row) {
  if (dragged.value && dragged.value.id !== row.id && siblings(view.value, row, dragged.value)) {
    event.preventDefault()
    event.dataTransfer.dropEffect = 'move'
    dropTarget.value = row.id
  }
}

function dragEnd() {
  dragged.value = null
  dropTarget.value = null
}

function drop(event, target) {
  if (dragged.value && target.id === dropTarget.value) {
    event.preventDefault()
    reorder(dragged.value, { target: target.id })
  }
  dragEnd()
}

async function reorder(row, { target, step }) {
  const key = view.value
  working.value = true
  error.value = ''
  notice.value = ''
  try {
    const ordered = (await allResources(key))
      .filter(item => siblings(key, item, row))
      .sort((a, b) => a.order - b.order || a.id - b.id)
    const index = ordered.findIndex(item => item.id === row.id)
    const order = target === undefined ? index + step : ordered.findIndex(item => item.id === target)
    if (index < 0 || order < 0 || order >= ordered.length || order === index) return
    await api(`resources/${key}/${row.id}`, { method: 'PATCH', body: { order } })
    notice.value = 'Order updated.'
    await load()
  } catch (err) {
    report(err, error)
  } finally {
    working.value = false
  }
}
</script>

<template>
  <main v-if="authenticated !== true" class="login">
    <div class="login-card">
      <div class="login-top">
        <div class="brand"><span class="brand-mark"><PanelIcon name="orbit"/></span> SMF Admin</div>
        <div class="topbar-actions">
          <AppearanceMenu v-model:mode="mode" v-model:accent="accent" :t="t"/>
          <select v-model="language" class="language" :aria-label="t('Language')">
            <option v-for="(label, code) in languages" :key="code" :value="code" :lang="code">{{ label }}</option>
          </select>
        </div>
      </div>
      <h1>{{ t('Forum admin') }}</h1>
      <p v-if="authenticated === null" role="status">{{ t('Checking session…') }}</p>
      <form v-else @submit.prevent="signIn">
        <label for="password">{{ t('Panel password') }}</label>
        <input id="password" v-model="password" type="password" autocomplete="current-password" required>
        <p v-if="sessionError" class="error" role="alert">{{ t(sessionError) }}</p>
        <button class="primary" :disabled="working">{{ t(working ? 'Signing in…' : 'Sign in') }}</button>
      </form>
    </div>
  </main>

  <div v-else class="shell">
    <aside class="sidebar">
      <a class="brand" href="#overview"><span class="brand-mark"><PanelIcon name="orbit"/></span> SMF Admin</a>
      <nav :aria-label="t('Admin navigation')">
        <a v-for="[key, label] in views" :key="key" :href="'#' + key" :aria-current="key === view ? 'page' : undefined">
          <PanelIcon :name="key" class="nav-icon"/>{{ t(label) }}
        </a>
      </nav>
      <div class="sidebar-links">
        <a class="sidebar-link" href="/docs" target="_blank" rel="noopener">
          {{ t('API documentation') }} <PanelIcon name="external"/>
        </a>
        <a v-if="forumUrl" class="sidebar-link" :href="forumUrl" target="_blank" rel="noopener">
          {{ t('Open forum') }} <PanelIcon name="external"/>
        </a>
      </div>
    </aside>

    <main class="workspace">
      <header class="topbar">
        <span>{{ spec ? t('Manage') + ' / ' + t(spec.label) : t('Forum overview') }}</span>
        <div class="topbar-actions">
          <AppearanceMenu v-model:mode="mode" v-model:accent="accent" :t="t"/>
          <select v-model="language" class="language" :aria-label="t('Language')">
            <option v-for="(label, code) in languages" :key="code" :value="code" :lang="code">{{ label }}</option>
          </select>
          <button class="quiet" type="button" @click="signOut">{{ t('Sign out') }}</button>
        </div>
      </header>
      <div class="content">
        <header class="page-title" :class="{ 'overview-heading': !spec }">
          <div>
            <h1>{{ t(heading) }}</h1>
            <p v-if="spec && !loading && !error">{{ t('Total records') }} · {{ formatNumber.format(total) }}</p>
          </div>
          <button v-if="spec" class="primary" :disabled="working" @click="openEditor(view)">
            <span aria-hidden="true">＋</span> {{ t(spec.create) }}
          </button>
        </header>

        <p v-if="notice" class="notice" role="status">{{ t(notice) }}</p>
        <div v-if="error" class="message error" role="alert">
          {{ t(error) }} <button class="secondary" @click="load">{{ t('Refresh') }}</button>
        </div>
        <p v-else-if="loading" class="message" role="status">{{ t('Loading data from SMF…') }}</p>
        <template v-else-if="!spec">
          <div class="stats">
            <a v-for="(resource, key) in resources" :key="key" :href="'#' + key" class="stat">
              <span>{{ t(resource.label) }}</span>
              <strong>{{ formatNumber.format(counts[key] ?? 0) }}</strong>
            </a>
          </div>
          <section class="surface" aria-labelledby="latest-title">
            <header class="section-title"><h2 id="latest-title">{{ t('Recent activity') }}</h2><a href="#topics">{{ t('All topics') }} →</a></header>
            <ul v-if="rows.length" class="activity">
              <li v-for="row in rows" :key="row.id">
                <button class="record-link" type="button" @click="openEditor('topics', row)">{{ row.subject }}</button>
                <span>{{ row.starter?.name || '—' }} · {{ t('Replies') }} {{ formatNumber.format(row.num_replies) }}</span>
              </li>
            </ul>
            <p v-else class="empty">{{ t('No topics yet.') }}</p>
          </section>
        </template>

        <section v-else class="surface" :aria-label="t(spec.label)">
          <div class="table-tools">
            <label class="search">
              <span class="sr-only">{{ t('Search this page') }}</span>
              <input v-model="search" type="search" :placeholder="t('Search this page')">
            </label>
            <span v-if="spec.ordered" class="hint">{{ t('Drag rows or use the arrows to reorder.') }}</span>
            <button type="button" class="secondary" :disabled="working" @click="load">{{ t('Refresh') }}</button>
          </div>
          <div v-if="filtered.length" class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th scope="col">ID</th>
                  <th scope="col">{{ t(spec.title === 'subject' ? 'Subject' : 'Name') }}</th>
                  <th v-for="[key, title] in spec.columns" :key="key" scope="col">{{ t(title) }}</th>
                  <th v-if="spec.ordered" scope="col">{{ t('Order') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in filtered" :key="row.id" :class="{ 'drop-target': dropTarget === row.id }"
                  @dragover="dragOver($event, row)" @drop="drop($event, row)">
                  <td class="muted">#{{ row.id }}</td>
                  <td><button class="record-link" type="button" :disabled="working" @click="openEditor(view, row)">{{ row[spec.title] }}</button></td>
                  <td v-for="[key] in spec.columns" :key="key">
                    <span :class="{ pill: key === 'state' }">{{ cell(row, key) }}</span>
                  </td>
                  <td v-if="spec.ordered">
                    <div class="order">
                      <span class="drag-handle" :draggable="!working" aria-hidden="true"
                        @dragstart="dragStart($event, row)" @dragend="dragEnd">⠿</span>
                      <button type="button" :aria-label="t('Move up') + ': ' + row[spec.title]" :disabled="working" @click="reorder(row, { step: -1 })">↑</button>
                      <button type="button" :aria-label="t('Move down') + ': ' + row[spec.title]" :disabled="working" @click="reorder(row, { step: 1 })">↓</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="empty">{{ t(search ? 'No matches on this page.' : 'No records yet.') }}</p>
          <footer class="pagination" v-if="total">
            <span>{{ formatNumber.format(offset + 1) }}–{{ formatNumber.format(Math.min(offset + pageSize, total)) }} {{ t('of') }} {{ formatNumber.format(total) }}</span>
            <div>
              <button type="button" class="secondary" :disabled="!offset || working" @click="goPage(offset - pageSize)">← {{ t('Back') }}</button>
              <button type="button" class="secondary" :disabled="offset + pageSize >= total || working" @click="goPage(offset + pageSize)">{{ t('Next') }} →</button>
            </div>
          </footer>
        </section>
      </div>
    </main>

    <dialog ref="dialog" aria-labelledby="editor-title" @close="closeEditor" @cancel="working && $event.preventDefault()">
      <template v-if="editor">
        <header class="dialog-head">
          <div>
            <small v-if="editor.id">{{ t(resources[editor.key].label) }} · #{{ editor.id }}</small>
            <h2 id="editor-title">{{ editor.deleting ? t('Delete record?') : editor.title ?? t(resources[editor.key].create) }}</h2>
          </div>
          <button type="button" class="close" :aria-label="t('Close')" :disabled="working" @click="dialog.close()">×</button>
        </header>
        <p v-if="editorLoading" class="dialog-body" role="status">{{ t('Loading record…') }}</p>
        <form v-else class="dialog-body" @submit.prevent="save">
          <template v-if="editor.deleting">
            <p><strong>{{ editor.title }}</strong> · {{ t('This record will be deleted.') }}</p>
            <p v-if="resources[editor.key].deleteHint">{{ t(resources[editor.key].deleteHint) }}</p>
          </template>
          <div v-else-if="Object.keys(editor.values).length" class="fields">
            <template v-for="field in resources[editor.key].fields" :key="field.key">
              <fieldset v-if="field.type === 'multi'" class="multi full-field">
                <legend>{{ t(field.label) }}</legend>
                <div class="choices">
                  <label v-for="option in options(field)" :key="option.id">
                    <input v-model="editor.values[field.key]" type="checkbox" :value="option.id"> {{ option.name }}
                  </label>
                </div>
              </fieldset>
              <BbcodeEditor v-else-if="field.type === 'bbcode'"
                :ref="component => registerBbcode(field.key, component)"
                class="full-field" :id="'edit-' + field.key" :label="t(field.label)"
                :value="editor.values[field.key]" :language="language" :scheme="scheme" :accent="accentColor">
              </BbcodeEditor>
              <label v-else :class="{
                'full-field': field.fullWidth || field.type === 'textarea',
                'start-row': field.startsRow,
                check: field.type === 'checkbox',
              }">
                <input v-if="field.type === 'checkbox'" v-model="editor.values[field.key]" type="checkbox">
                <span>{{ t(field.label) }}</span>
                <textarea v-if="field.type === 'textarea'" v-model="editor.values[field.key]" :required="field.required" rows="4"></textarea>
                <select v-else-if="field.options" v-model="editor.values[field.key]" :required="field.required"
                  @change="editor.key === 'boards' && field.key === 'category' && (editor.values.parent = 0)">
                  <option v-if="field.required" value="" disabled>{{ t('Select…') }}</option>
                  <option v-for="option in options(field)" :key="option.id" :value="option.id">{{ option.name }}</option>
                </select>
                <input v-else-if="field.type !== 'checkbox'" v-model="editor.values[field.key]" :type="field.type || 'text'"
                  :required="field.required || (!editor.id && field.requiredOnCreate)" :min="field.min"
                  :autocomplete="field.type === 'password' ? 'new-password' : undefined">
              </label>
            </template>
          </div>
          <p v-if="editorError" class="error" role="alert">{{ t(editorError) }}</p>
          <footer class="dialog-actions">
            <template v-if="editor.deleting">
              <button type="button" class="secondary" :disabled="working" @click="editor.deleting = false; editorError = ''">{{ t('Back') }}</button>
              <button class="danger" :disabled="working">{{ t('Delete') }}</button>
            </template>
            <template v-else>
              <button v-if="editor.id && Object.keys(editor.values).length && editor.deletable" class="danger-link" type="button"
                :disabled="working" @click="confirmDelete">{{ t('Delete') }}</button>
              <button type="button" class="secondary" :disabled="working" @click="dialog.close()">{{ t('Cancel') }}</button>
              <button v-if="Object.keys(editor.values).length" class="primary" :disabled="working">{{ t('Save') }}</button>
            </template>
          </footer>
        </form>
      </template>
    </dialog>
  </div>
</template>
