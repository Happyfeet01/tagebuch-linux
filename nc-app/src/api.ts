import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { encryptFile, isEncryptionEnabled, isUnlocked } from './crypto'

type Ocs<T> = { ocs: { data: T } }

const unwrap = <T>(p: Promise<{ data: Ocs<T> }>): Promise<T> => p.then((r) => r.data.ocs.data)

export interface EntryLocation {
	name?: string
	lat?: number
	lon?: number
}

export interface Entry {
	id?: number
	date: string
	time: string | null
	heading: string
	body: string
	rating: number | null
	tags: string[]
	trackers: Record<string, unknown>
	location: EntryLocation | null
	attachments: string[]
	encrypted?: number
	created?: string | null
	modified?: string | null
}

export interface Settings {
	reminder_timezone?: string
	reminder_zone: string
	reminder_sent_date: string
	reminder_enabled: string
	theme: string
	accent: string
	font: string
	photo_folder: string
	email: string
}

export interface Photo {
	etag?: string
	id?: number
	path: string
	name: string
	year: string
}

export interface Stats {
	total_entries: number
	total_days: number
	total_words: number
	current_streak: number
	longest_streak: number
	average_rating: number | null
	per_month: Record<string, number>
}

// Short-lived metadata only, in this app instance. Never cache decrypted entries or blobs.
const metadata = new Map<string, { expires: number, value: unknown }>()
let metadataGeneration = 0
function invalidateMetadata() {
	metadataGeneration++
	metadata.clear()
}
async function cachedMetadata<T>(key: string, fetch: () => Promise<T>, ttl: number, refresh = false): Promise<T> {
	const hit = metadata.get(key)
	if (!refresh && hit && hit.expires > Date.now()) return structuredClone(hit.value) as T
	const generation = metadataGeneration
	const value = await fetch()
	if (generation === metadataGeneration) metadata.set(key, { expires: Date.now() + ttl, value: structuredClone(value) })
	return value
}

export const api = {
	mailImportStatus: () => unwrap<Record<string, string>>(axios.get(generateOcsUrl('/apps/tagebuch/api/mail-import/status'))),
	runMailImport: () => unwrap<Record<string, string>>(axios.post(generateOcsUrl('/apps/tagebuch/api/mail-import/run'))),
	dayContext: (date: string, calendar: string) =>
		unwrap<{ calendars: { id: string, name: string }[], events: string[], photos: Photo[] }>(
			axios.get(generateOcsUrl('/apps/tagebuch/api/day-context'), { params: { date, calendar, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone } })),
	entries: (from?: string, to?: string) =>
		unwrap<Entry[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/entries'), { params: { from, to } })),
	day: (date: string) => unwrap<Entry[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/day/' + date))),
	saveEntry: (e: Partial<Entry> & { date: string, expectedModified?: string | null }) =>
		unwrap<Entry>(axios.post(generateOcsUrl('/apps/tagebuch/api/entry'), e)),
	deleteEntry: (date: string, time?: string) =>
		unwrap<{ deleted: boolean }>(axios.delete(generateOcsUrl('/apps/tagebuch/api/entry'), { params: { date, time } })),
	search: (q: string, tag?: string, since?: string, until?: string, minRating?: number) =>
		unwrap<Entry[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/search'), { params: { q, tag, since, until, min_rating: minRating } })),
	onThisDay: () => unwrap<Entry[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/on-this-day'))),
	tags: () => unwrap<string[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/tags'))),
	stats: () => unwrap<Stats>(axios.get(generateOcsUrl('/apps/tagebuch/api/stats'))),
	templates: () => unwrap<string[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/templates'))),
	template: (name: string) => unwrap<{ name: string, body: string }>(axios.get(generateOcsUrl('/apps/tagebuch/api/templates/' + encodeURIComponent(name)))),
	saveTemplate: (name: string, body: string) => unwrap<{ name: string }>(axios.post(generateOcsUrl('/apps/tagebuch/api/templates'), { name, body })),
	attachment: async (date: string, file: File) => {
		let upload = file
		if (isEncryptionEnabled()) {
			if (!isUnlocked()) throw new Error('Tresor ist gesperrt – Anhang kann nicht verschlüsselt werden.')
			upload = await encryptFile(file)
		}
		const fd = new FormData()
		fd.append('file', upload, upload.name)
		return unwrap<{ path: string }>(axios.post(generateOcsUrl(`/apps/tagebuch/api/entry/${date}/attachment`), fd))
	},
	attachmentData: (date: string, name: string) =>
		axios.get(generateOcsUrl(`/apps/tagebuch/api/entry/${date}/attachment/${encodeURIComponent(name)}`), { responseType: 'arraybuffer' })
			.then((r) => r.data as ArrayBuffer),
	onThisDayYears: (signal?: AbortSignal, refresh = false) => cachedMetadata('years:' + new Date().toDateString(), () => unwrap<string[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/on-this-day/years'), { signal, params: { refresh: refresh ? 1 : 0 } })), 60000, refresh),
	onThisDayPhotos: (year?: string, signal?: AbortSignal, refresh = false) => cachedMetadata('photos:' + new Date().toDateString() + ':' + (year ?? ''), () => unwrap<Photo[]>(axios.get(generateOcsUrl('/apps/tagebuch/api/on-this-day/photos'), { params: { year, refresh: refresh ? 1 : 0 }, signal })), 60000, refresh),
	photoLocation: (path: string) => unwrap<{ location: { lat: number, lon: number } | null }>(
		axios.get(generateOcsUrl('/apps/tagebuch/api/photo-location'), { params: { path } })),
	photoData: (path: string, signal?: AbortSignal, version?: string) =>
		axios.get(generateOcsUrl('/apps/tagebuch/api/photo'), { params: { path, version }, signal, responseType: 'arraybuffer' })
			.then((r) => r.data as ArrayBuffer),
	settings: () => unwrap<Settings>(axios.get(generateOcsUrl('/apps/tagebuch/api/settings'))),
	saveSettings: async (s: Partial<Settings>) => {
		const result = await unwrap<Record<string, string>>(axios.post(generateOcsUrl('/apps/tagebuch/api/settings'), s))
		invalidateMetadata()
		return result
	},
	tokenInfo: (t: string) => unwrap<{ user: string, date: string }>(axios.get(generateOcsUrl('/apps/tagebuch/api/token/' + t))),
}

export const stars = (rating: number | null): string => (rating === null ? '' : '★'.repeat(rating) + '☆'.repeat(5 - rating))

export const formatDate = (date: string, time: string | null): string => {
	const [y, m, d] = date.split('-')
	return `${d}.${m}.${y}` + (time ? ` ${time}` : '')
}
