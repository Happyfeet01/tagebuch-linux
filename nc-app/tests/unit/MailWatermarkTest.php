<?php

declare(strict_types=1);

namespace OCA\Tagebuch\Tests\Unit;

use OCA\Tagebuch\BackgroundJob\MailInJob;
use PHPUnit\Framework\TestCase;

class MailWatermarkTest extends TestCase {
	public function testWatermarkKeyFitsAppConfigLimit(): void {
		$scope = hash('sha256', 'mail.example:993:account:123');
		$key = MailInJob::watermarkKey($scope);
		$this->assertLessThanOrEqual(64, strlen($key));
		$this->assertSame($key, MailInJob::watermarkKey($scope));
		$this->assertNotSame($key, MailInJob::watermarkKey(hash('sha256', 'mail.example:993:account:124')));
	}
}
