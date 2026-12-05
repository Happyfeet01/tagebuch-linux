<?php

declare(strict_types=1);

namespace OCA\Tagebuch\BackgroundJob;

use OCA\Tagebuch\AppInfo\Application;
use OCA\Tagebuch\Service\EntryService;
use OCA\Tagebuch\Service\MailInParser;
use OCA\Tagebuch\Service\TokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

class MailInJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private IConfig $config,
		private IAppConfig $appConfig,
		private EntryService $entryService,
		private TokenService $tokens,
		private LoggerInterface $logger,
		private \OCP\IDBConnection $db,
		private \OCP\Lock\ILockingProvider $locking,
	) {
		parent::__construct($time);
		$this->setInterval(300);
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$this->importNow();
	}

	public function importNow(): void {
		$key = 'tagebuch/mail-import';
		$this->locking->acquireLock($key, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
		try {
			$this->importMailbox();
		} catch (\Throwable $e) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'failed');
			$this->logger->error('Tagebuch Mail-in: unexpected failure', ['app' => Application::APP_ID, 'exceptionType' => get_class($e), 'line' => $e->getLine()]);
			throw $e;
		} finally {
			$this->locking->releaseLock($key, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	/** AppConfig keys must not exceed 64 characters. */
	public static function watermarkKey(string $scope): string {
		return 'mail_watermark_' . substr($scope, 0, 48);
	}

	private function importMailbox(): void {
		$this->config->setAppValue(Application::APP_ID, 'mail_last_attempt', gmdate('c'));
		$this->config->setAppValue(Application::APP_ID, 'mail_status', 'running');
		if (!function_exists('imap_open')) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'missing_imap');
			$this->logger->warning('Tagebuch Mail-in: PHP IMAP extension missing', ['app' => Application::APP_ID]);
			return;
		}
		$host = $this->config->getAppValue(Application::APP_ID, 'imap_host', '');
		$user = $this->config->getAppValue(Application::APP_ID, 'imap_user', '');
		$password = $this->appConfig->getValueString(Application::APP_ID, 'imap_password', '');
		if ($host === '' || $user === '' || $password === '') {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'not_configured');
			$this->logger->debug('Tagebuch Mail-in: configuration incomplete', ['app' => Application::APP_ID]);
			return;
		}
		$port = (int) $this->config->getAppValue(Application::APP_ID, 'imap_port', '993');
		$ssl = $this->config->getAppValue(Application::APP_ID, 'imap_ssl', '1') !== '0';
		if (!$ssl) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'tls_required');
			return;
		}
		$mailbox = sprintf('{%s:%d/imap%s}INBOX', $host, $port, $ssl ? '/ssl' : '');

		$stream = @imap_open($mailbox, $user, $password);
		if ($stream === false) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'connection_failed');
			$this->logger->warning('Tagebuch Mail-in: imap_open fehlgeschlagen (' . $mailbox . ')', ['app' => Application::APP_ID]);
			return;
		}

		// Baseline excludes already-read legacy messages; new arrivals are independent of Seen.
		$status = imap_status($stream, $mailbox, SA_UIDVALIDITY | SA_UIDNEXT);
		if ($status === false || $status->uidvalidity <= 0 || $status->uidnext <= 0) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'mailbox_failed');
			imap_close($stream);
			return;
		}
		$scope = hash('sha256', $host . ':' . $port . ':' . $user . ':' . $status->uidvalidity);
		$key = self::watermarkKey($scope);
		$watermark = $this->config->getAppValue(Application::APP_ID, $key, '');
		if ($watermark === '') {
			$watermark = (string) $status->uidnext;
			$this->config->setAppValue(Application::APP_ID, $key, $watermark);
		}
		// Avoid relying on server-specific OR support in the PHP IMAP search implementation.
		$ids = imap_search($stream, 'ALL', SE_UID);
		$imported = 0;
		$failed = 0;
		$this->logger->debug('Tagebuch Mail-in: mailbox messages ' . count($ids ?: []), ['app' => Application::APP_ID]);
		if (is_array($ids)) {
			foreach ($ids as $id) {
				try {
					$receipt = 'mail-' . substr(hash('sha256', $scope . ':' . $id), 0, 48);
					$q = $this->db->getQueryBuilder();
					$q->select('revision')->from('tagebuch_state')->where($q->expr()->eq('state_key', $q->createNamedParameter($receipt)));
					$result = $q->executeQuery();
					$done = $result->fetchOne() !== false;
					$result->closeCursor();
					if ($done) {
						continue;
					}
					$overview = imap_fetch_overview($stream, (string) $id, FT_UID);
					if (!$overview || ($id < (int) $watermark && !empty($overview[0]->seen))) {
						continue;
					}
					if (($overview[0]->size ?? 0) > 40 * 1024 * 1024) {
						$failed++;
						continue;
					}
					$header = imap_fetchheader($stream, $id, FT_UID);
					$content = imap_body($stream, $id, FT_UID | FT_PEEK);
					if ($header === false || $content === false) {
						$failed++;
						continue;
					}
					$raw = rtrim($header, "\r\n") . "\r\n\r\n" . $content;
					$token = MailInParser::extractToken($raw);
					$info = $token !== null ? $this->tokens->verify($token) : null;
					if ($info === null) {
						$failed++;
						$this->logger->warning('Tagebuch Mail-in: message skipped (missing, invalid or expired token)', ['app' => Application::APP_ID]);
						continue;
					}
					$body = MailInParser::extractOrderedBody($raw);
					$media = MailInParser::extractMedia($raw);
					if (trim($body) === '' && $media === []) {
						$failed++;
						$this->logger->warning('Tagebuch Mail-in: message skipped (empty or unsupported MIME body)', ['app' => Application::APP_ID]);
						continue;
					}
					$vaultLock = 'tagebuch/vault/' . hash('sha256', $info['user']);
					$this->locking->acquireLock($vaultLock, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
					try {
					$this->db->beginTransaction();
					try {
						$q = $this->db->getQueryBuilder();
						$q->select('revision')->from('tagebuch_state')
							->where($q->expr()->eq('user_id', $q->createNamedParameter($info['user'])))
							->andWhere($q->expr()->eq('state_key', $q->createNamedParameter('vault')));
						$result = $q->executeQuery();
						$hasVault = $result->fetchOne() !== false;
						$result->closeCursor();
						if ($hasVault) {
							throw new \RuntimeException('Client vault prevents plaintext mail import');
						}
						// Store the receipt in the same DB transaction as the diary entry.
						$q = $this->db->getQueryBuilder();
						$q->insert('tagebuch_state')->values([
							'user_id' => $q->createNamedParameter($info['user']),
							'state_key' => $q->createNamedParameter($receipt),
							'payload' => $q->createNamedParameter('1'),
							'revision' => $q->createNamedParameter(bin2hex(random_bytes(16))),
						]);
						$q->executeStatement();
						$this->storeMailEntry($info['user'], $info['date'], $body, $media);
						$this->db->commit();
					} catch (\Throwable $e) {
						$this->db->rollBack();
						throw $e;
					}
					} finally {
						$this->locking->releaseLock($vaultLock, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
					}
					$imported++;
					imap_setflag_full($stream, (string) $id, '\\Seen', ST_UID);
				} catch (\Throwable $e) {
					$failed++;
					$this->logger->error('Tagebuch Mail-in: message import failed', ['app' => Application::APP_ID]);
				}
			}
		}
		imap_close($stream);
		$this->config->setAppValue(Application::APP_ID, 'mail_last_count', (string) $imported);
		$this->config->setAppValue(Application::APP_ID, 'mail_failed_count', (string) $failed);
		$this->config->setAppValue(Application::APP_ID, 'mail_status', $failed > 0 ? 'partial' : 'ok');
		if ($imported > 0) $this->config->setAppValue(Application::APP_ID, 'mail_last_success', gmdate('c'));
		$this->logger->debug('Tagebuch Mail-in: imported ' . $imported, ['app' => Application::APP_ID]);
	}

	private function storeMailEntry(string $userId, string $date, string $body, array $media): void {
		$service = $this->entryService->forUser($userId);
		$existing = $service->entriesForDay($date);
		foreach ($service->listEntries() as $entry) {
			if (!empty($entry['encrypted'])) {
				throw new \RuntimeException('Encrypted diary cannot receive plaintext mail');
			}
		}
		$used = array_column($existing, 'time');
		$time = count($existing) === 0 ? null : date('H:i:s');
		while ($time !== null && in_array($time, $used, true)) {
			$time = date('H:i:s', strtotime($time) + 1);
		}
		$attachments = [];
		foreach ($media as $file) {
			$path = $service->addAttachment($date, $file['name'], $file['content'], true);
			$attachments[] = $path;
			$body = str_replace('[[tagebuch-media:' . $file['name'] . ']]', '[[tagebuch-media:' . basename($path) . ']]', $body);
		}
		$service->saveEntry(['date' => $date, 'time' => $time, 'heading' => 'Per E-Mail', 'body' => $body, 'attachments' => $attachments]);
	}
}
