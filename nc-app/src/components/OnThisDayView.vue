<script setup lang="ts">
import InlineMail from './InlineMail.vue'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { api, type Entry, type Photo } from '../api'
import { mimeForName, decryptPayload, attachmentName, decryptFile, isEncryptedAttachment } from '../crypto'
import { formatDate, stars } from '../api'

const props = defineProps<{ entries: Entry[] }>()
const emit = defineEmits<{ open: [entry: Entry] }>()

const years = ref<string[]>([])
const photos = ref<Record<string, Photo[]>>({})
const yearErrors = ref<Record<string, boolean>>({})
const yearLoading = ref('')
let yearController: AbortController | undefined
let listController: AbortController | undefined
const loading = ref(true)
const listError = ref(false)
const pages = ref<Record<string, number>>({})
const pageSize = 12
const urls = ref<Record<string, string>>({})
const isVideo = (name: string) => mimeForName(name).startsWith('video/')

const displayEntries = ref<Entry[]>([])
watch(() => props.entries, async (entries, _, cleanup) => {
	let active = true
	cleanup(() => { active = false })
	const rows = await Promise.all(entries.map(async entry => {
		if (!entry.encrypted) return entry
		const payload = await decryptPayload(entry.body)
		return payload ? { ...entry, ...payload } : { ...entry, heading: 'Verschlüsselter Eintrag', body: '', attachments: [] }
	}))
	if (active) displayEntries.value = rows
}, { immediate: true })
const groups = computed(() => [...new Set([...years.value, ...displayEntries.value.map(e => e.date.slice(0, 4))])].sort().reverse().map(year => {
	const items = photos.value[year] ?? []
	const videos = items.filter(photo => isVideo(photo.name)).length
	return { year, entries: displayEntries.value.filter(e => e.date.startsWith(year + '-')), items, images: items.length - videos, videos, loaded: year in photos.value }
}))

const attachmentUrls = ref<Record<string, string>>({})
const attachmentKey = (entry: Entry, path: string) => entry.date + '/' + path
const attachmentBusy = ref<Record<string, boolean>>({})
let alive = true
async function previewAttachment(entry: Entry, path: string) {
	const key = attachmentKey(entry, path)
	if (attachmentBusy.value[key] || attachmentUrls.value[key]) return
	attachmentBusy.value[key] = true
	try {
		const stored = path.split('/').pop() ?? path
		const data = await api.attachmentData(entry.date, stored)
		const blob = isEncryptedAttachment(stored) ? await decryptFile(data, attachmentName(path)) : new Blob([data], { type: mimeForName(attachmentName(path)) })
		if (alive) attachmentUrls.value[key] = URL.createObjectURL(blob)
	} catch { if (alive) attachmentUrls.value[key] = '' }
	finally { if (alive) attachmentBusy.value[key] = false }
}
onUnmounted(() => { alive = false; Object.values(attachmentUrls.value).forEach(url => URL.revokeObjectURL(url)) })
const visible = (year: string, items: Photo[]) => items.slice((pages.value[year] ?? 0) * pageSize, ((pages.value[year] ?? 0) + 1) * pageSize)

async function loadYear(year: string, refresh = false) {
	yearController?.abort()
	const controller = new AbortController()
	yearController = controller
	yearLoading.value = year
	yearErrors.value[year] = false
	try {
		const items = await api.onThisDayPhotos(year, controller.signal, refresh)
		if (!controller.signal.aborted) photos.value[year] = items
	} catch {
		if (!controller.signal.aborted) yearErrors.value[year] = true
	} finally {
		if (yearController === controller) yearLoading.value = ''
	}
}

const photoBusy = ref<Record<string, boolean>>({})
async function previewPhoto(item: Photo) {
	if (photoBusy.value[item.path] || urls.value[item.path]) return
	photoBusy.value[item.path] = true
	try {
		const data = await api.photoData(item.path, undefined, item.etag)
		if (alive) urls.value[item.path] = URL.createObjectURL(new Blob([data], { type: mimeForName(item.name) }))
	} catch { if (alive) urls.value[item.path] = '' }
	finally { if (alive) photoBusy.value[item.path] = false }
}
onUnmounted(() => Object.values(urls.value).forEach(url => URL.revokeObjectURL(url)))
let generation = 0
async function loadAll(refresh = false) {
	const current = ++generation
	await loadYears(refresh)
	for (const year of years.value) {
		if (!alive || current !== generation) break
		await loadYear(year, refresh)
	}
}

async function loadYears(refresh = false) {
	listController?.abort()
	const controller = new AbortController()
	listController = controller
	loading.value = true
	listError.value = false
	try {
		const result = await api.onThisDayYears(controller.signal, refresh)
		if (!controller.signal.aborted) years.value = result
	} catch {
		if (!controller.signal.aborted) listError.value = true
	} finally {
		if (listController === controller) loading.value = false
	}
}

async function refreshMedia() {
	yearController?.abort()
	photos.value = {}
	yearErrors.value = {}
	pages.value = {}
	Object.values(urls.value).forEach(url => URL.revokeObjectURL(url))
	urls.value = {}
	await loadAll(true)
}
onMounted(() => loadAll())
onUnmounted(() => { listController?.abort(); yearController?.abort() })
</script>

<template>
	<div class="onthisday">
		<div  class="gallery">
			<div class="gallery-heading"><h3>Erinnerungen an diesem Tag</h3><button type="button" :disabled="loading || !!yearLoading || Object.values(photoBusy).some(Boolean)" @click="refreshMedia">Aktualisieren</button></div>
			<p v-if="loading" class="hint">Lade Jahresübersicht …</p>
			<p v-else-if="listError" role="status">Die Jahresübersicht konnte nicht geladen werden. <button type="button" @click="loadAll()">Erneut versuchen</button></p>
			<p v-else-if="!groups.length" class="hint">Keine Erinnerungen gefunden.</p>
			<section v-for="group in groups" :key="group.year" class="memory-year">
				<header class="year-heading"><h2>{{ group.year }}</h2><span class="hint">Vor {{ new Date().getFullYear() - Number(group.year) }} {{ new Date().getFullYear() - Number(group.year) === 1 ? 'Jahr' : 'Jahren' }}</span></header>
				<p v-if="!group.entries.length" class="hint">Keine Tagebucheinträge vorhanden.</p>
				<article v-for="entry in group.entries" :key="entry.id ?? entry.date + (entry.time ?? '')" class="memory-entry">
					<p class="hint">{{ formatDate(entry.date, entry.time?.slice(0, 5) || null) }}</p>
					<h3>{{ entry.heading || 'Erinnerung' }}</h3>
					<p v-if="entry.rating !== null" class="rating">{{ stars(entry.rating) }}</p>
					<InlineMail v-if="entry.body.includes('[[tagebuch-media:')" :body="entry.body" :date="entry.date" :attachments="entry.attachments" />
					<p v-else class="memory-text">{{ entry.body }}</p>
					<div v-if="entry.attachments.length" class="grid">
						<div v-for="path in entry.attachments" :key="path">
							<template v-if="attachmentUrls[attachmentKey(entry, path)]">
								<img v-if="mimeForName(attachmentName(path)).startsWith('image/')" class="attachment-preview" :src="attachmentUrls[attachmentKey(entry, path)]" :alt="attachmentName(path)">
								<video v-else-if="isVideo(attachmentName(path))" class="attachment-preview" :src="attachmentUrls[attachmentKey(entry, path)]" controls preload="metadata" />
								<a v-else :href="attachmentUrls[attachmentKey(entry, path)]" :download="attachmentName(path)">{{ attachmentName(path) }}</a>
							</template>
							<button v-else type="button" class="attachment-button" :disabled="attachmentBusy[attachmentKey(entry, path)]" @click="previewAttachment(entry, path)">{{ attachmentBusy[attachmentKey(entry, path)] ? 'Lädt …' : attachmentUrls[attachmentKey(entry, path)] === '' ? 'Erneut laden' : attachmentName(path) }}</button>
						</div>
					</div>
					<button type="button" @click="emit('open', entry)">Vollständigen Eintrag öffnen</button>
				</article>
				<div v-if="years.includes(group.year)" class="day-media">
					<p v-if="yearLoading === group.year" role="status">Lade Medien für {{ group.year }} …</p>
					<p v-else-if="yearErrors[group.year]" role="status">Medien konnten nicht geladen werden. <button type="button" :disabled="!!yearLoading" @click="loadYear(group.year)">Erneut versuchen</button></p>
					<p v-else-if="group.loaded && !group.items.length" class="hint">Keine Medien an diesem Tag.</p>
					<div class="grid">
						<template v-for="p in visible(group.year, group.items)" :key="p.path">
							<a v-if="urls[p.path]" :href="urls[p.path]" target="_blank" rel="noopener" class="tile" :aria-label="p.name">
								<video v-if="isVideo(p.name)" :src="urls[p.path]" muted preload="metadata" />
								<img v-else :src="urls[p.path]" :alt="p.name">
							</a>
							<button v-else type="button" class="tile filename" :disabled="photoBusy[p.path]" @click="previewPhoto(p)">{{ photoBusy[p.path] ? 'Lädt …' : urls[p.path] === '' ? 'Erneut laden' : p.name }}</button>
						</template>
					</div>
					<div v-if="group.items.length > pageSize" class="pages">
						<button type="button" :disabled="(pages[group.year] ?? 0) === 0" @click="pages[group.year] = (pages[group.year] ?? 0) - 1">Zurück</button>
						<span aria-live="polite">{{ (pages[group.year] ?? 0) + 1 }} / {{ Math.ceil(group.items.length / pageSize) }}</span>
						<button type="button" :disabled="((pages[group.year] ?? 0) + 1) * pageSize >= group.items.length" @click="pages[group.year] = (pages[group.year] ?? 0) + 1">Weiter</button>
					</div>
				</div>
			</section>
		</div>
	</div>
</template>

<style scoped>
.onthisday {
	display: flex;
	flex-direction: column;
	gap: 16px;
}
.memory-year { display: grid; gap: 12px; padding: 18px 0; border-top: 1px solid var(--color-border); }
.year-heading { display: flex; align-items: baseline; gap: 12px; }
.year-heading h2 { margin: 0; font-size: 1.5rem; }
.memory-entry { padding: 14px; border: 0; background: var(--color-background-hover); border-radius: 14px; min-width: 0; }
.memory-text { white-space: pre-wrap; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 5; -webkit-box-orient: vertical; overflow: hidden; }
.rating { color: var(--color-text-maxcontrast); }
.attachment-preview { width: 100%; max-height: 180px; object-fit: contain; }
.attachment-button { max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
.gallery-heading { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.gallery h3 {
	margin: 0 0 8px;
}
.hint {
	color: var(--color-text-maxcontrast);
}
.grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
	gap: 8px;
}
.tile {
	position: relative;
	display: block;
	border: 0;
	border-radius: 12px;
	overflow: hidden;
	aspect-ratio: 1;
	background: var(--color-main-background);
}
.tile img, .tile video {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}
.folder, .pages {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 8px 0;
}
.folder {
	width: 100%;
	justify-content: flex-start;
	padding: 8px 14px;
	min-height: 44px;
}
.folder span:last-child { margin-inline-start: auto; }
.pages { justify-content: center; }
.tile.filename {
	padding: 6px;
	font-size: 0.8em;
	word-break: break-all;
}
</style>
