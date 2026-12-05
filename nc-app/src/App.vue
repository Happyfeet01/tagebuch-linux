<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type Entry } from './api'
import { initializeVault } from './crypto'
import JournalBrowser from './components/JournalBrowser.vue'
import EntryList from './components/EntryList.vue'
import CalendarView from './components/CalendarView.vue'
import OnThisDayView from './components/OnThisDayView.vue'
import DayContext from './components/DayContext.vue'
import EditorView from './components/EditorView.vue'
import SearchView from './components/SearchView.vue'
import SettingsView from './components/SettingsView.vue'

type View = 'timeline' | 'calendar' | 'onthisday' | 'search' | 'settings' | 'browse' | 'new'

const editor = ref<InstanceType<typeof EditorView>>()
const ready = ref(false)
const startupError = ref('')
const view = ref<View>('timeline')
const entries = ref<Entry[]>([])
const onThisDayEntries = ref<Entry[]>([])
const memoriesLoading = ref(false)
const memoriesError = ref(false)
let reloadGeneration = 0
const fresh = ref(false)
const editorId = ref<number>()
const editorDate = ref<string | null>(null)

const todayIso = (): string => {
	const t = new Date()
	return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`
}

const newDate = ref(todayIso())

const chooseDate = async () => {
	if (editor.value && !await editor.value.flushDraft()) return
	newDate.value = todayIso()
	editorDate.value = null
	view.value = 'new'
}

const reload = async () => {
	const generation = ++reloadGeneration
	memoriesLoading.value = true
	memoriesError.value = false
	// Independent requests: a slow anniversary endpoint must not block startup.
	void api.onThisDay().then(rows => {
		if (generation === reloadGeneration) onThisDayEntries.value = rows
	}).catch(() => {
		if (generation === reloadGeneration) memoriesError.value = true
	}).finally(() => {
		if (generation === reloadGeneration) memoriesLoading.value = false
	})
	const rows = await api.entries()
	if (generation === reloadGeneration) entries.value = rows
}

const openEntry = (entry: Entry) => {
	fresh.value = false
	editorId.value = entry.id
	editorDate.value = entry.date
}

const openDate = async (date: string, newEntry = false) => {
	if (editor.value && !await editor.value.flushDraft()) return
	fresh.value = newEntry
	editorId.value = undefined
	editorDate.value = date
}

const showView = async (v: View) => {
	if (editor.value && !await editor.value.flushDraft()) return
	view.value = v
	editorDate.value = null
}

onMounted(async () => {
	try {
		await reload()
		await initializeVault(entries.value.find(entry => entry.encrypted)?.body)
		ready.value = true
	} catch {
		startupError.value = 'Tagebuch konnte nicht geladen werden. Prüfe die Verbindung und lade die Seite neu.'
		return
	}
	const token = document.getElementById('tagebuch')?.dataset.token ?? ''
	if (token !== '') {
		try {
			const info = await api.tokenInfo(token)
			editorDate.value = info.date
		} catch {
			editorDate.value = todayIso()
		}
	}
})
</script>

<template>
	<div class="tagebuch-app">
		<p v-if="!ready" role="status">{{ startupError || 'Tagebuch wird geladen …' }}</p>
		<header v-if="ready" class="journal-header"><div class="journal-brand"><span>Mein Tagebuch</span><button type="button" class="new" @click="chooseDate">+ Neu</button></div><nav class="tabs" aria-label="Tagebuch-Navigation">
			<button type="button" :class="{ active: view === 'timeline' && editorDate === null }" @click="showView('timeline')">Timeline</button>
			<button type="button" :class="{ active: view === 'calendar' && editorDate === null }" @click="showView('calendar')">Kalender</button>
			<button type="button" :class="{ active: view === 'onthisday' && editorDate === null }" @click="showView('onthisday')">An diesem Tag</button>
			<button type="button" :class="{ active: view === 'search' && editorDate === null }" @click="showView('search')">Suche</button>
			<button type="button" :class="{ active: view === 'settings' && editorDate === null }" @click="showView('settings')">Einstellungen</button>
			<button type="button" :class="{ active: view === 'browse' && editorDate === null }" @click="showView('browse')">Orte &amp; Anhänge</button>
		</nav></header>

		<main v-if="ready">
			<EditorView ref="editor"
				v-if="editorDate !== null"
				:key="editorDate + (editorId ?? '') + fresh"
				:fresh="fresh"
				:entry-id="editorId"
				:date="editorDate"
				@saved="reload"
				@closed="editorDate = null"
			/>
			<template v-else>
				<div v-if="view === 'new'">
				<form class="new-entry" @submit.prevent="openDate(newDate, true)">
					<label>Datum des Eintrags <input v-model="newDate" type="date" required></label>
					<button type="submit">Eintrag anlegen</button>
				</form>
				<DayContext v-if="newDate" :date="newDate" preview />
				</div>
				<EntryList
					v-else-if="view === 'timeline'"
					:entries="entries"
					empty-text="Noch keine Einträge – leg oben mit „+ Neu“ los."
					@open="openEntry"
				/>
				<CalendarView v-else-if="view === 'calendar'" :entries="entries" @select="openDate" />
				<div v-else-if="view === 'onthisday'">
				<p v-if="memoriesLoading" role="status">Erinnerungen werden geladen …</p>
				<p v-else-if="memoriesError" role="status">Einträge konnten nicht aktualisiert werden. <button type="button" @click="reload">Erneut versuchen</button></p>
				<OnThisDayView
					:entries="onThisDayEntries"
					@open="openEntry"
				/></div>
				<JournalBrowser v-else-if="view === 'browse'" :entries="entries" @open="openEntry" />
				<SearchView v-else-if="view === 'search'" @open="openEntry" />
				<SettingsView :entries="entries" v-else-if="view === 'settings'" @imported="reload" />
			</template>
		</main>
	</div>
</template>

<style scoped>
:global(#tagebuch) {
	width: 100%;
	height: 100%;
	min-height: 0;
	min-width: 0;
	overflow-y: auto;
}

.tagebuch-app {
	padding: 24px clamp(16px, 4vw, 36px);
	max-width: 960px;
	width: 100%;
	margin: 0 auto;
	min-height: 100%;
	box-sizing: border-box;
	background: var(--color-main-background);
	color: var(--color-main-text);
}
.journal-header { display: grid; gap: 12px; margin-bottom: 24px; }
.journal-brand { display: flex; justify-content: space-between; align-items: center; gap: 12px; font-size: 1.55rem; font-weight: 700; letter-spacing: -.025em; }
.journal-brand .new { background: var(--color-primary-element); color: var(--color-primary-element-text); border: 0; border-radius: 12px; min-height: 44px; padding: 8px 16px; font-size: .9rem; }
.tabs { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; padding: 4px; background: var(--color-background-hover); border-radius: 14px; }
.tabs button { flex: 0 0 auto; border: 0; background: transparent; color: var(--color-main-text); border-radius: 10px; padding: 8px 12px; min-height: 44px; cursor: pointer; font-weight: 500; }
.tabs button.active { background: var(--color-main-background); color: var(--color-main-text); font-weight: 700; box-shadow: 0 1px 5px #00000014; }
.tabs button:focus-visible, .journal-brand button:focus-visible { outline: 2px solid var(--color-primary-element); outline-offset: 2px; }
.new-entry { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.tagebuch-app main { min-width: 0; max-width: 100%; }
@media (max-width: 540px) {
	.tagebuch-app { padding: 16px 12px; }
	.journal-header { gap: 10px; margin-bottom: 18px; }
	.tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
	.tabs button { padding: 6px 4px; font-size: .8rem; white-space: normal; line-height: 1.25; }
	.new-entry { align-items: stretch; }
	.new-entry label { min-width: 0; flex: 1 1 100%; }
	.new-entry input { max-width: 100%; box-sizing: border-box; }
}
</style>
