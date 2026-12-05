<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { api } from '../api'
import { mimeForName } from '../crypto'

const props = defineProps<{ body: string, date: string, attachments: string[] }>()
const parts = computed(() => props.body.split(/(\[\[tagebuch-media:mail-[a-f0-9]{32}(?:-\d+)?\.[a-z0-9]+\]\])/g).filter(Boolean).map(text => {
	const name = /^\[\[tagebuch-media:(.+)\]\]$/.exec(text)?.[1]
	return { text, name: name && props.attachments.some(path => path === props.date + '-assets/' + name) ? name : undefined }
}))
const urls = ref<Record<string, string>>({})
const failures = ref<Record<string, boolean>>({})
const busy = ref<Record<string, boolean>>({})
let generation = 0
function clear() {
	generation++
	Object.values(urls.value).forEach(url => URL.revokeObjectURL(url))
	urls.value = {}
	failures.value = {}
	busy.value = {}
}
watch(() => [props.date, props.body, ...props.attachments], clear)
onUnmounted(clear)
async function load(name: string) {
	if (busy.value[name] || urls.value[name]) return
	const current = generation
	busy.value[name] = true
	failures.value[name] = false
	try {
		const data = await api.attachmentData(props.date, name)
		if (current === generation) urls.value[name] = URL.createObjectURL(new Blob([data], { type: mimeForName(name) }))
	} catch {
		if (current === generation) failures.value[name] = true
	} finally {
		if (current === generation) busy.value[name] = false
	}
}
</script>
<template>
	<div class="inline-mail">
		<template v-for="(part, index) in parts" :key="index">
			<template v-if="part.name">
				<img v-if="urls[part.name] && mimeForName(part.name).startsWith('image/')" :src="urls[part.name]" alt="Foto aus der E-Mail">
				<video v-else-if="urls[part.name]" :src="urls[part.name]" controls preload="metadata" />
				<button v-else type="button" :disabled="busy[part.name]" @click="load(part.name)">{{ busy[part.name] ? 'Lädt …' : failures[part.name] ? 'Erneut versuchen' : 'Medium anzeigen' }}</button>
			</template>
			<span v-else>{{ part.text }}</span>
		</template>
	</div>
</template>
<style scoped>
.inline-mail { white-space: pre-wrap; overflow-wrap: anywhere; min-width: 0; }
.inline-mail img, .inline-mail video { display: block; max-width: 100%; max-height: 440px; border-radius: 12px; margin: 8px 0; }
</style>
