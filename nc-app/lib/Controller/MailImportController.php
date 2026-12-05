<?php

declare(strict_types=1);

namespace OCA\Tagebuch\Controller;

use OCA\Tagebuch\AppInfo\Application;
use OCA\Tagebuch\BackgroundJob\MailInJob;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Lock\LockedException;

class MailImportController extends OCSController {
	public function __construct(string $appName, IRequest $request, private IConfig $config, private MailInJob $job) {
		parent::__construct($appName, $request);
	}

	// Default Nextcloud admin and CSRF checks intentionally remain enabled.
	#[ApiRoute(verb: 'GET', url: '/api/mail-import/status')]
	public function status(): DataResponse {
		$data = [];
		foreach (['status', 'last_attempt', 'last_success', 'last_count', 'failed_count'] as $key) {
			$data[$key] = $this->config->getAppValue(Application::APP_ID, 'mail_' . $key, '');
		}
		return new DataResponse($data);
	}

	#[ApiRoute(verb: 'POST', url: '/api/mail-import/run')]
	public function run(): DataResponse {
		try {
			$this->job->importNow();
		} catch (LockedException $e) {
			return new DataResponse(['error' => 'busy'], 409);
		} catch (\Throwable $e) {
			$this->config->setAppValue(Application::APP_ID, 'mail_status', 'failed');
			return new DataResponse(['error' => 'failed'], 500);
		}
		return $this->status();
	}
}
