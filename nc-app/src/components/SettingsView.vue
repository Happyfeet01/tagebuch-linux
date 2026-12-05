<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type Entry, type Settings } from '../api'
import { hasEncryptionSetup, isEncryptionEnabled, isUnlocked, lockEncryption, setupEncryption, unlockEncryption } from '../crypto'
import Templates from './Templates.vue'
import Archive from './Archive.vue'
import DiariumImport from './DiariumImport.vue'

import DiariumExport from './DiariumExport.vue'
import StatsView from './StatsView.vue'
defineProps<{ entries: Entry[] }>()
const statsOpen = ref(false)
const emit = defineEmits<{ imported: [] }>()
const settings = ref<Settings | null>(null)
const mailStatus = ref<Record<string, string> | null>(null)
const mailBusy = ref(false)
const mailError = ref('')
const mailLabels: Record<string, string> = {ok: 'Abruf abgeschlossen', partial: 'Einige Nachrichten konnten nicht importiert werden', running: 'Abruf läuft', missing_imap: 'PHP-IMAP fehlt', not_configured: 'IMAP nicht eingerichtet', connection_failed: 'Verbindung fehlgeschlagen', mailbox_failed: 'Postfach nicht verfügbar', tls_required: 'TLS erforderlich', failed: 'Abruf fehlgeschlagen'}
async function loadMailStatus() {
	try { mailStatus.value = await api.mailImportStatus() } catch { mailStatus.value = null }
}
async function runMailImport() {
	mailBusy.value = true
	mailError.value = ''
	try { mailStatus.value = await api.runMailImport(); emit('imported') }
	catch { mailError.value = 'Abruf fehlgeschlagen oder bereits aktiv.'; await loadMailStatus() }
	finally { mailBusy.value = false }
}
const loadError = ref(false)
const loading = ref(false)
const message = ref('')
const encPassword = ref('')
const encMessage = ref('')
const encState = ref<'setup' | 'locked' | 'unlocked'>('setup')

const refreshEncState = () => {
	if (!isEncryptionEnabled()) encState.value = 'setup'
	else if (!hasEncryptionSetup()) encState.value = 'setup'
	else encState.value = isUnlocked() ? 'unlocked' : 'locked'
}

const onEncAction = async () => {
	encMessage.value = ''
	try {
		if (encState.value === 'setup') {
			if (encPassword.value.length < 8) {
				encMessage.value = 'Passwort mindestens 8 Zeichen.'
				return
			}
			await setupEncryption(encPassword.value)
			encMessage.value = 'Verschlüsselung aktiviert. Neue Einträge werden clientseitig verschlüsselt.'
		} else if (encState.value === 'locked') {
			if (!(await unlockEncryption(encPassword.value))) {
				encMessage.value = 'Passwort falsch.'
				return
			}
			encMessage.value = 'Entsperrt.'
		} else {
			lockEncryption()
			encMessage.value = 'Gesperrt.'
		}
		encPassword.value = ''
	} catch (e) {
		encMessage.value = 'Fehler: ' + (e as Error).message
	}
	refreshEncState()
}

async function loadSettings() {
	loading.value = true
	loadError.value = false
	try { settings.value = await api.settings(); refreshEncState() }
	catch { loadError.value = true }
	finally { loading.value = false }
}
onMounted(() => { void loadSettings(); void loadMailStatus() })

const save = async () => {
	if (!settings.value) return
	message.value = ''
	try {
		await api.saveSettings({
			reminder_enabled: settings.value.reminder_enabled,
			reminder_timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
			theme: settings.value.theme,
			accent: settings.value.accent,
			font: settings.value.font,
			photo_folder: settings.value.photo_folder,
		})
		settings.value = await api.settings()
		message.value = 'Gespeichert.'
	} catch {
		message.value = 'Fehler beim Speichern.'
	}
}
</script>

<template>
	<div v-if="loading" role="status">Einstellungen werden geladen …</div>
	<div v-else-if="loadError" role="status">Einstellungen konnten nicht geladen werden. <button type="button" @click="loadSettings">Erneut versuchen</button></div>
	<div v-else-if="settings" class="settings">
		<h2>Einstellungen</h2>
		<p v-if="settings.email">
			Erinnerungs-Mails gehen an deine Nextcloud-E-Mail: <strong>{{ settings.email }}</strong>
			(Versand über die SMTP-Einstellungen der Nextcloud-Systemeinstellungen).
		</p>
		<p v-else class="warn">
			Am Nextcloud-Benutzer ist keine E-Mail-Adresse hinterlegt – bitte in den
			Nextcloud-Nutzereinstellungen eintragen.
		</p>
		<label class="row">
			<input v-model="settings.reminder_enabled" type="checkbox" true-value="1" false-value="0">
			Schreib-Erinnerung beim nächsten Hintergrundlauf ab 20 Uhr ({{ settings.reminder_zone }})
		</label>
		<p v-if="settings.reminder_enabled === '1'">Letzter erfolgreicher Versand: {{ settings.reminder_sent_date || 'bisher keiner' }}</p>
		<label class="row">
			Design:
			<select v-model="settings.theme">
				<option value="system">System</option>
				<option value="light">Hell</option>
				<option value="dark">Dunkel</option>
			</select>
		</label>
		<label class="row">
			Foto-Ordner für „An diesem Tag“:
			<input v-model="settings.photo_folder" type="text" placeholder="z. B. Fotos" class="photo-folder">
		</label>
		<p class="hint">
			Fotos/Videos aus diesem Ordner (Struktur <code>&lt;Ordner&gt;/&lt;Jahr&gt;/&lt;Monat&gt;/</code>,
			optional mit Tages-Unterordner <code>&lt;Tag&gt;</code>) werden in der Ansicht
			„An diesem Tag“ für frühere Jahre angezeigt.
		</p>
		<button type="button" @click="save">Speichern</button>
		<p v-if="message" class="message">{{ message }}</p>

		<section v-if="mailStatus">
			<h3>Mailimport (Administration)</h3>
			<p>{{ mailLabels[mailStatus.status] || 'Noch kein Abruf protokolliert' }}</p>
			<p>Letzter Versuch: {{ mailStatus.last_attempt || '–' }}</p>
			<p>Letzter erfolgreicher Import: {{ mailStatus.last_success || '–' }}</p>
			<p>Importiert: {{ mailStatus.last_count || '0' }} · Nicht verarbeitet: {{ mailStatus.failed_count || '0' }}</p>
			<button type="button" :disabled="mailBusy" @click="runMailImport">{{ mailBusy ? 'Rufe ab …' : 'Jetzt abrufen' }}</button>
			<p v-if="mailError" role="status">{{ mailError }}</p>
			<p class="hint">Der zentrale Abruf ist nur für Administratoren verfügbar. Bei aktivem Tresor ist kein Klartextimport möglich.</p>
		</section>
		<h3>Schreiben und Daten</h3>
		<Templates />
		<Archive />
		<details><summary>Import und Export</summary>
			<DiariumImport @imported="emit('imported')" />
			<DiariumExport :entries="entries" />
		</details>
		<details @toggle="statsOpen = ($event.target as HTMLDetailsElement).open">
			<summary>Statistik</summary><StatsView v-if="statsOpen" />
		</details>

		<h3>Verschlüsselung (clientseitig, AES-GCM)</h3>
		<p v-if="encState === 'setup'">
			Aktiviere die Verschlüsselung mit einem App-Passwort. Der Schlüssel wird per PBKDF2 aus dem
			Passwort abgeleitet und nur in diesem Browser gehalten – die Nextcloud-Datenbank enthält dann
			nur Ciphertext. <strong>Ohne Passwort sind verschlüsselte Einträge nicht wiederherstellbar.</strong>
		</p>
		<p v-else-if="encState === 'locked'">Verschlüsselung ist eingerichtet, aber gesperrt. Zum Entsperren App-Passwort eingeben.</p>
		<p v-else>Verschlüsselung aktiv und entsperrt. Neue Einträge werden verschlüsselt gespeichert.</p>
		<div class="row">
			<input v-model="encPassword" type="password" :placeholder="encState === 'setup' ? 'Neues App-Passwort (min. 8 Zeichen)' : 'App-Passwort'">
			<button type="button" @click="onEncAction">
				{{ encState === 'setup' ? 'Aktivieren' : encState === 'locked' ? 'Entsperren' : 'Sperren' }}
			</button>
		</div>
		<p v-if="encMessage" class="message">{{ encMessage }}</p>
	</div>
</template>

<style scoped>
.settings {
	max-width: min(100%, 720px);
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 10px;
}
.row {
	display: flex;
	gap: 10px;
	align-items: center;
}
.warn {
	color: var(--color-warning);
}
.hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
	margin: 0;
}
.photo-folder {
	flex: 1;
}
.message { color: var(--color-success); }
.settings details { border: 1px solid var(--color-border); border-radius: 12px; padding: 12px; background: var(--color-main-background); min-width: 0; }
.settings summary { cursor: pointer; font-weight: 600; padding: 4px 0; }
.settings h3 { margin: 18px 0 2px; }
.settings input:not([type=checkbox]), .settings select { box-sizing: border-box; max-width: 100%; min-width: 0; }
@media(max-width: 540px){.row{flex-wrap:wrap}.settings{width:100%}}
</style>
