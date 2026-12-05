<?php

declare(strict_types=1);

namespace OCA\Tagebuch\Tests\Unit;

use OCA\Tagebuch\Service\MailInParser;
use PHPUnit\Framework\TestCase;

class MailInParserTest extends TestCase {
	private const TOKEN = '0123456789abcdef0123456789abcdef';

	public function testExtractTokenFromToHeader(): void {
		$raw = "From: lars@example.com\r\nTo: tagebuch+" . self::TOKEN . "@cloud.example\r\nSubject: Re: Tagebuch\r\n\r\nHallo\r\n";
		$this->assertSame(self::TOKEN, MailInParser::extractToken($raw));
	}

	public function testExtractTokenFromSubject(): void {
		$raw = "From: lars@example.com\r\nSubject: [tagebuch:" . strtoupper(self::TOKEN) . "]\r\n\r\nHallo\r\n";
		$this->assertSame(self::TOKEN, MailInParser::extractToken($raw));
	}

	public function testExtractTokenMissing(): void {
		$this->assertNull(MailInParser::extractToken("From: a@b.c\r\nSubject: Hallo\r\n\r\nText\r\n"));
	}

	public function testExtractBodyPlain(): void {
		$raw = "From: a@b.c\r\nSubject: x\r\n\r\nErste Zeile\nZweite Zeile\n";
		$this->assertSame("Erste Zeile\nZweite Zeile", MailInParser::extractBody($raw));
	}

	public function testExtractBodyQuotedPrintable(): void {
		$raw = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nGr=C3=BC=C3=9Fe\n";
		$this->assertSame('Grüße', MailInParser::extractBody($raw));
	}

	public function testExtractBodyBase64(): void {
		$raw = "Content-Transfer-Encoding: base64\r\n\r\n" . base64_encode("Hallo Welt") . "\r\n";
		$this->assertSame('Hallo Welt', MailInParser::extractBody($raw));
	}

	public function testExtractBodyHtmlIsStripped(): void {
		$raw = "Content-Type: text/html; charset=utf-8\r\n\r\n<p>Hallo <b>Welt</b></p>\n";
		$this->assertSame('Hallo Welt', MailInParser::extractBody($raw));
	}

	public function testExtractFrom(): void {
		$raw = "From: Lars <lars@example.com>\r\n\r\nText\r\n";
		$this->assertSame('lars@example.com', MailInParser::extractFrom($raw));
	}

	public function testAppleMailMultipartAlternative(): void {
		$plain = "Was für ein Tag! 🙄\r\n\r\nZweiter Absatz.";
		$raw = "Content-Type: multipart/alternative;\r\n\tboundary=\"Apple-Mail-Test\"\r\n\r\n"
			. "Preamble\r\n--Apple-Mail-Test\r\nContent-Type: text/html; charset=utf-8\r\n"
			. "Content-Transfer-Encoding: base64\r\n\r\n" . base64_encode('<p>HTML-Duplikat</p>') . "\r\n"
			. "--Apple-Mail-Test\r\nContent-Type: text/plain;\r\n charset=utf-8\r\n"
			. "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($plain), 20)
			. "--Apple-Mail-Test--\r\nEpilogue";
		$this->assertSame("Was für ein Tag! 🙄\n\nZweiter Absatz.", MailInParser::extractBody($raw));
	}

	public function testNestedMultipartIgnoresAttachments(): void {
		$raw = "Content-Type: multipart/mixed; boundary=outer\r\n\r\n"
			. "--outer\r\nContent-Type: text/plain; name=notes.txt\r\nContent-Disposition: attachment\r\n\r\nNicht importieren\r\n"
			. "--outer\r\nContent-Type: multipart/alternative; boundary=inner\r\n\r\n"
			. "--inner\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nGr=C3=BC=C3=9Fe\r\n"
			. "--inner\r\nContent-Type: text/html\r\n\r\n<p>Duplikat</p>\r\n--inner--\r\n"
			. "--outer\r\nContent-Type: application/octet-stream\r\n\r\nDatei\r\n--outer--\r\n";
		$this->assertSame('Grüße', MailInParser::extractBody($raw));
	}

	public function testHtmlFallbackPreservesLineBreaks(): void {
		$raw = "Content-Type: multipart/alternative; boundary=x\n\n"
			. "--x\nContent-Type: text/plain\n\n\n"
			. "--x\nContent-Type: text/html; charset=utf-8\n\n<p>Hallo &amp; Welt<br>Zeile</p><script>hidden</script>\n--x--\n";
		$this->assertSame("Hallo & Welt\nZeile", MailInParser::extractBody($raw));
	}

	public function testMalformedMultipartAndInvalidBase64AreNotImported(): void {
		$this->assertSame('', MailInParser::extractBody("Content-Type: multipart/mixed; boundary=x\n\nMIME-Rohdaten"));
		$this->assertSame('', MailInParser::extractBody("Content-Transfer-Encoding: base64\n\n!!!"));
	}

	public function testNonUtf8Charset(): void {
		if (!function_exists('mb_convert_encoding')) {
			$this->markTestSkipped('mbstring unavailable');
		}
		$raw = "Content-Type: text/plain; charset=ISO-8859-1\nContent-Transfer-Encoding: quoted-printable\n\nGr=FC=DFe";
		$this->assertSame('Grüße', MailInParser::extractBody($raw));
	}

	public function testInlinePngAndTextSegments(): void {
		$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=';
		$raw = "Content-Type: multipart/mixed; boundary=x\r\n\r\n"
			. "--x\r\nContent-Type: text/plain\r\n\r\nErster Absatz\r\n"
			. "--x\r\nContent-Type: image/png\r\nContent-Disposition: inline; filename=photo.png\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $png . "\r\n"
			. "--x\r\nContent-Type: text/plain\r\n\r\nZweiter Absatz\r\n--x--\r\n";
		$this->assertSame("Erster Absatz\n\nZweiter Absatz", MailInParser::extractBody($raw));
		$media = MailInParser::extractMedia($raw);
		$this->assertCount(1, $media);
		$this->assertSame(base64_decode($png), $media[0]['content']);
		$this->assertStringEndsWith('.png', $media[0]['name']);
	}
	public function testRejectDisguisedMedia(): void {
		$this->expectException(\UnexpectedValueException::class);
		MailInParser::extractMedia("Content-Type: image/png\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('<?php echo 1;'));
	}
	public function testExternalImageIsNotFetched(): void {
		$this->assertSame([], MailInParser::extractMedia("Content-Type: text/html\r\n\r\n<img src=\"https://example.invalid/pixel.png\">"));
	}
}
