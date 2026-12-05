<?php

declare(strict_types=1);

namespace OCA\Tagebuch\Service;

final class MailInParser {
	public static function extractToken(string $raw): ?string {
		if (preg_match('/tagebuch\+([a-f0-9]{32})@/i', $raw, $m) === 1) {
			return strtolower($m[1]);
		}
		if (preg_match('/\[tagebuch:([a-f0-9]{32})\]/i', $raw, $m) === 1) {
			return strtolower($m[1]);
		}
		return null;
	}

	public static function extractBody(string $raw): string {
		$raw = str_replace("\r\n", "\n", $raw);
		return self::parsePart($raw, 0)['text'];
	}

	public static function extractOrderedBody(string $raw): string {
		return self::parsePart(str_replace("\r\n", "\n", $raw), 0, true)['text'];
	}

	/** @return array{type: string, text: string} */
	private static function parsePart(string $raw, int $depth, bool $inline = false): array {
		$empty = ['type' => '', 'text' => ''];
		if ($depth > 20 || !str_contains($raw, "\n\n")) {
			return $empty;
		}
		[$headers, $body] = explode("\n\n", $raw, 2);
		$headers = preg_replace('/\n[ \t]+/', ' ', $headers) ?? $headers;
		preg_match('/^Content-Type:[ \t]*([^\n]+)/mi', $headers, $m);
		$contentType = $m[1] ?? 'text/plain';
		$type = strtolower(trim(explode(';', $contentType, 2)[0]));
		if ($inline && (str_starts_with($type, 'image/') || str_starts_with($type, 'video/'))) {
			$media = self::extractMedia($raw);
			return $media === [] ? $empty : ['type' => 'media', 'text' => '[[tagebuch-media:' . $media[0]['name'] . ']]'];
		}
		preg_match('/^Content-Disposition:[ \t]*([^\n]+)/mi', $headers, $m);
		$disposition = $m[1] ?? '';
		if (strtolower(trim(explode(';', $disposition, 2)[0])) === 'attachment'
			|| preg_match('/;\s*(?:filename|name)(?:\*[^=;]*)?\s*=/i', $disposition . ';' . $contentType) === 1) {
			return $empty;
		}

		if (str_starts_with($type, 'multipart/')) {
			$boundary = self::parameter($contentType, 'boundary');
			if ($boundary === '' || strlen($boundary) > 70) {
				return $empty;
			}
			$pattern = '/^--' . preg_quote($boundary, '/') . '(--)?[ \t]*$/m';
			if (!preg_match_all($pattern, $body, $matches, PREG_OFFSET_CAPTURE)) {
				return $empty;
			}
			$parts = [];
			foreach ($matches[0] as $i => [$marker, $offset]) {
				if (($matches[1][$i][0] ?? '') === '--') {
					break;
				}
				if (!isset($matches[0][$i + 1])) {
					break;
				}
				$start = $offset + strlen($marker) + 1;
				$end = $matches[0][$i + 1][1];
				$part = self::parsePart(substr($body, $start, max(0, $end - $start)), $depth + 1, $inline);
				if ($part['text'] !== '') {
					$parts[] = $part;
				}
			}
			if ($type === 'multipart/alternative') {
				foreach ($parts as $part) {
					if ($part['type'] === 'text/plain') {
						return $part;
					}
				}
			}
			// Only import the main body, not additional inline files or forwarded messages.
			if ($type === 'multipart/mixed' || ($inline && $type === 'multipart/related')) {
				return ['type' => 'text/plain', 'text' => implode("\n\n", array_column($parts, 'text'))];
			}
			return $parts[0] ?? $empty;
		}

		if (!in_array($type, ['text/plain', 'text/html'], true)) {
			return $empty;
		}
		preg_match('/^Content-Transfer-Encoding:[ \t]*(\S+)/mi', $headers, $m);
		$encoding = strtolower($m[1] ?? '7bit');
		if ($encoding === 'base64') {
			$decoded = base64_decode($body, true);
			if ($decoded === false) {
				return $empty;
			}
			$body = $decoded;
		} elseif ($encoding === 'quoted-printable') {
			$body = quoted_printable_decode($body);
		} elseif (!in_array($encoding, ['7bit', '8bit', 'binary'], true)) {
			return $empty;
		}
		$charset = self::parameter($contentType, 'charset');
		if ($charset !== '' && strcasecmp($charset, 'UTF-8') !== 0 && function_exists('mb_convert_encoding')) {
			try {
				$body = mb_convert_encoding($body, 'UTF-8', $charset);
			} catch (\ValueError $e) {
				return $empty;
			}
		}
		if ($type === 'text/html') {
			$body = preg_replace('~<(head|script|style)\b[^>]*>.*?</\1\s*>~is', '', $body) ?? $body;
			$body = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6])\s*>~i', "\n", $body) ?? $body;
			$body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		$body = str_replace(["\r\n", "\r"], "\n", $body);
		if (preg_match('//u', $body) !== 1) {
			return $empty;
		}
		return ['type' => $type, 'text' => trim($body)];
	}


	/** @return list<array{name: string, content: string}> */
	public static function extractMedia(string $raw): array {
		if (strlen($raw) > 40 * 1024 * 1024) {
			throw new \LengthException('Mail exceeds size limit');
		}
		$media = [];
		$total = 0;
		self::collectMedia(str_replace("\r\n", "\n", $raw), 0, $media, $total);
		return $media;
	}

	private static function collectMedia(string $raw, int $depth, array &$media, int &$total): void {
		if ($depth > 20 || !str_contains($raw, "\n\n")) {
			return;
		}
		[$headers, $body] = explode("\n\n", $raw, 2);
		$headers = preg_replace('/\n[ \t]+/', ' ', $headers) ?? $headers;
		preg_match('/^Content-Type:[ \t]*([^\n]+)/mi', $headers, $m);
		$ct = $m[1] ?? 'text/plain';
		$type = strtolower(trim(explode(';', $ct, 2)[0]));
		if (str_starts_with($type, 'multipart/')) {
			$boundary = self::parameter($ct, 'boundary');
			if ($boundary === '' || strlen($boundary) > 70) {
				return;
			}
			if (!preg_match_all('/^--' . preg_quote($boundary, '/') . '(--)?[ \t]*$/m', $body, $matches, PREG_OFFSET_CAPTURE)) {
				return;
			}
			foreach ($matches[0] as $i => [$marker, $offset]) {
				if (($matches[1][$i][0] ?? '') === '--' || !isset($matches[0][$i + 1])) {
					break;
				}
				$start = $offset + strlen($marker) + 1;
				self::collectMedia(substr($body, $start, max(0, $matches[0][$i + 1][1] - $start)), $depth + 1, $media, $total);
			}
			return;
		}
		$extensions = [
			'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
			'image/gif' => 'gif', 'image/heic' => 'heic', 'image/heif' => 'heif',
			'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
		];
		if (!isset($extensions[$type])) {
			return;
		}
		preg_match('/^Content-Transfer-Encoding:[ \t]*(\S+)/mi', $headers, $m);
		// Binary transport is intentionally excluded: line normalization would corrupt it.
		$encoding = strtolower($m[1] ?? '');
		if ($encoding !== 'base64') {
			throw new \UnexpectedValueException('Unsupported media transfer encoding');
		}
		$bytes = base64_decode($body, true);
		if ($bytes === false || $bytes === '') {
			throw new \UnexpectedValueException('Invalid media encoding');
		}
		$total += strlen($bytes);
		if ($total > 25 * 1024 * 1024 || count($media) >= 20) {
			throw new \LengthException('Mail media limit exceeded');
		}
		$detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
		if ($detected !== $type) {
			throw new \UnexpectedValueException('Media type mismatch');
		}
		// Generated names avoid traversal, active extensions and header injection.
		$hash = hash('sha256', $bytes);
		$name = 'mail-' . substr($hash, 0, 32) . '.' . $extensions[$type];
		foreach ($media as $existing) {
			if ($existing['name'] === $name) {
				return;
			}
		}
		$media[] = ['name' => $name, 'content' => $bytes];
	}

	private static function parameter(string $header, string $name): string {
		$pattern = '/;\s*' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|([^;\s]+))/i';
		if (preg_match($pattern, $header, $m) !== 1) {
			return '';
		}
		return $m[2] ?? $m[1];
	}

	public static function extractFrom(string $raw): string {
		$raw = str_replace("\r\n", "\n", $raw);
		$headers = explode("\n\n", $raw, 2)[0];
		if (preg_match('/^From:\s*(.+)$/mi', $headers, $m) === 1) {
			if (preg_match('/<([^>]+)>/', $m[1], $addr) === 1) {
				return trim($addr[1]);
			}
			return trim($m[1]);
		}
		return '';
	}
}
