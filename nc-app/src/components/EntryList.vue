<script setup lang="ts">
import { displayPlace } from '../placeNames'
import { computed, ref, watch } from 'vue'
import { decryptPayload } from '../crypto'
import type { Entry } from '../api'
import { formatDate, stars } from '../api'

const props = defineProps<{ entries: Entry[], emptyText: string, details?: boolean, resolved?: boolean }>()
const display = ref<Entry[]>([])
const limit = ref(40)
const visible = computed(() => display.value.slice(0, limit.value))
watch(() => props.entries, async (rows, _, onCleanup) => {
	let current = true
	onCleanup(() => { current = false })
	const resolved = await Promise.all(rows.map(async entry => {
		if (props.resolved || !entry.encrypted) return entry
		const payload = await decryptPayload(entry.body)
		return payload ? { ...entry, heading: payload.heading, body: payload.body, location: payload.location, tags: payload.tags, trackers: payload.trackers } : { ...entry, body: '', heading: 'Verschlüsselter Eintrag' }
	}))
	if (current) display.value = resolved
}, { immediate: true })
const emit = defineEmits<{ open: [entry: Entry] }>()
</script>

<template>
	<div class="entry-list">
		<p v-if="entries.length === 0" class="empty">{{ emptyText }}</p>
		<button
			v-for="entry in visible"
			:key="entry.id ?? entry.date + (entry.time ?? '')"
			class="entry-row"
			type="button"
			@click="emit('open', entry)"
		>
			<span class="entry-date">{{ formatDate(entry.date, entry.time?.slice(0, 5) || null) }}</span>
			<span v-if="entry.rating !== null" class="entry-stars">{{ stars(entry.rating) }}</span>
			<span class="entry-title">{{ entry.heading || firstLine(entry.body) || '(ohne Text)' }}</span>
			<span v-if="details && displayPlace(entry.location)" class="entry-tags">{{ displayPlace(entry.location) }}</span>
			<span v-if="details && entry.attachments.length" class="entry-tags">{{ entry.attachments.length }} {{ entry.attachments.length === 1 ? 'Anhang' : 'Anhänge' }}</span>
			<span v-if="entry.heading && entry.body" class="entry-preview">{{ entry.body.slice(0, 320) }}</span>
			<span v-for="tag in entry.tags" :key="tag" class="entry-tag">#{{ tag }}</span>
		</button>
		<button v-if="display.length > limit" type="button" @click="limit += 40">Weitere Einträge laden ({{ display.length - limit }})</button>
	</div>
</template>

<script lang="ts">
export default {
	methods: {
		firstLine(body: string): string {
			const line = body.trim().split('\n')[0] ?? ''
			return line.length > 80 ? line.slice(0, 80) + '…' : line
		},
	},
}
</script>

<style scoped>
.entry-list { display: flex; flex-direction: column; gap: 8px; }
.empty { color: var(--color-text-maxcontrast); }
.entry-row { display: flex; flex-wrap: wrap; align-items: center; gap: 5px 10px; width: 100%; min-width: 0; height: auto; white-space: normal; text-align: left; padding: 14px 16px; border: 0; border-radius: 14px; background: var(--color-background-hover); color: var(--color-main-text); cursor: pointer; }
.entry-row:hover { background: var(--color-background-dark); }
.entry-row:focus-visible { outline: 2px solid var(--color-primary-element); outline-offset: 2px; }
.entry-date { color: var(--color-text-maxcontrast); font-size: .82em; font-weight: 500; }
.entry-stars { color: var(--color-main-text); font-size: .85em; letter-spacing: .03em; }
.entry-title { flex: 1 1 100%; font-size: 1.08em; font-weight: 650; line-height: 1.4; overflow-wrap: anywhere; }
.entry-preview { flex: 1 1 100%; font-size: .9em; color: var(--color-text-maxcontrast); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
.entry-tags { font-size: .8em; color: var(--color-text-maxcontrast); overflow-wrap: anywhere; }
.entry-tag { font-size: .78em; padding: 2px 8px; border-radius: 8px; background: var(--color-main-background); color: var(--color-main-text); overflow-wrap: anywhere; }
@media(max-width: 420px) { .entry-row { padding: 12px; } }
</style>
